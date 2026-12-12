<?php

namespace App\Domains\Orderpick;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Audit\AuditLog;
use App\Domains\Orderpick\Dpd\DpdClient;
use App\Domains\Orderpick\Dpd\DpdError;
use App\Domains\Orderpick\Dpd\DpdSettings;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * The label of a shipment (ADR 0056). Only DPD makes labels; pickup, pallet and own transport need none. A label is
 * made once per shipment and kept encrypted: asking again prints the same label, never a second parcel. A lock per
 * shipment stops a double tap from ordering two.
 */
final class ShippingLabels
{
    /** Parked copies of made labels on local disk (not the database or cache, which can fail together). */
    private const string KEPT_DIR = 'orderpick-labels/';

    public function __construct(
        private readonly DpdSettings $settings,
        private readonly DpdClient $dpd,
        private readonly ArticleDirectory $articles,
        private readonly AuditLog $audit,
    ) {}

    public function needed(PickOrder $order): bool
    {
        return $order->shippingMethod === 'dpd';
    }

    public function available(PickOrder $order): bool
    {
        return $this->needed($order) && $this->settings->ready();
    }

    /**
     * The label of a shipment as PDF; made at DPD the first time.
     *
     * @return array{pdf: string, file_name: string}
     *
     * @throws ShipmentRefused
     */
    public function label(PickOrder $order, string $shipmentId, User $actor): array
    {
        $shipment = Shipment::query()->select([...Shipment::COLUMNS, 'label_pdf'])->where('web_order_id', $order->id)->find($shipmentId)
            ?? throw new ShipmentRefused(404, 'shipment_not_found');
        if (! $this->needed($order)) {
            throw new ShipmentRefused(409, 'label_not_needed');
        }
        $fileName = 'Label '.$order->number.($shipment->number > 1 ? '-'.$shipment->number : '').'.pdf';
        $stored = self::stored($shipment);
        if ($stored !== null) {
            return ['pdf' => $stored, 'file_name' => $fileName];
        }
        if (! $this->settings->ready()) {
            throw new ShipmentRefused(409, 'label_not_configured');
        }
        $lock = Cache::lock('orderpick_label:'.$shipment->id, 60);
        if (! $lock->get()) {
            throw new ShipmentRefused(409, 'label_busy');
        }
        try {
            $fresh = Shipment::query()->select(['id', 'label_pdf'])->find($shipment->id);
            $stored = $fresh === null ? null : self::stored($fresh);
            if ($stored !== null) {
                return ['pdf' => $stored, 'file_name' => $fileName];
            }
            // A label DPD made earlier but the database never took: store it now, never order a second parcel.
            $kept = self::kept($shipment->id);
            if ($kept !== null) {
                $this->keep($shipment, $order, $kept);

                return ['pdf' => $kept['pdf'], 'file_name' => $fileName];
            }
            try {
                $made = $this->dpd->create($order, $shipment->number, $this->grams($order, $shipment->id));
            } catch (DpdError $error) {
                Log::warning('DPD label refused', ['order' => $order->number, 'status' => $error->httpStatus]);

                throw new ShipmentRefused(502, 'label_failed', message: $error->getMessage());
            }
            // The parcel exists at DPD now: park it outside the database first, so a failed save never orders a second one.
            Log::info('DPD label made', ['order' => $order->number, 'shipment' => $shipment->number, 'tracking_code' => $made['tracking_code']]);
            self::park($shipment, $order, $made);
            if (! $this->keep($shipment, $order, $made)) {
                return ['pdf' => $made['pdf'], 'file_name' => $fileName];
            }
            $this->audit->record('orderpick.label', $actor->id, ['order' => $order->number, 'shipment' => $shipment->number, 'tracking_code' => $made['tracking_code']]);

            return ['pdf' => $made['pdf'], 'file_name' => $fileName];
        } finally {
            $lock->release();
        }
    }

    /**
     * Stores a made label with the shipment and forgets the parked copy; false (and logged) when the database fails.
     *
     * @param  array{pdf: string, tracking_code: ?string}  $made
     */
    private function keep(Shipment $shipment, PickOrder $order, array $made): bool
    {
        try {
            $shipment->forceFill(['label_pdf' => Crypt::encryptString(base64_encode($made['pdf'])), 'tracking_code' => $made['tracking_code'], 'label_at' => now()])->save();
        } catch (\Throwable $error) {
            Log::error('DPD label not stored', ['order' => $order->number, 'shipment' => $shipment->number, 'tracking_code' => $made['tracking_code'], 'error' => $error::class]);

            return false;
        }
        try {
            Storage::disk('local')->delete(self::KEPT_DIR.$shipment->id);
        } catch (\Throwable) {
            // A leftover parked copy is harmless: the stored label is read first.
        }

        return true;
    }

    /**
     * Parks a made label (encrypted) on local disk before it goes to the database; a failure is logged and never
     * stops the picker getting the label.
     *
     * @param  array{pdf: string, tracking_code: ?string}  $made
     */
    private static function park(Shipment $shipment, PickOrder $order, array $made): void
    {
        try {
            Storage::disk('local')->put(self::KEPT_DIR.$shipment->id, Crypt::encryptString((string) json_encode(['pdf' => base64_encode($made['pdf']), 'tracking_code' => $made['tracking_code']])));
        } catch (\Throwable $error) {
            Log::error('DPD label not parked', ['order' => $order->number, 'shipment' => $shipment->number, 'tracking_code' => $made['tracking_code'], 'error' => $error::class]);
        }
    }

    /**
     * The parked label of a shipment, if DPD made one that is not stored yet.
     *
     * @return array{pdf: string, tracking_code: ?string}|null
     */
    private static function kept(string $shipmentId): ?array
    {
        try {
            $parked = Storage::disk('local')->get(self::KEPT_DIR.$shipmentId);
        } catch (\Throwable) {
            return null;
        }
        if (! is_string($parked)) {
            return null;
        }
        try {
            $data = json_decode(Crypt::decryptString($parked), true);
        } catch (DecryptException) {
            return null;
        }
        $pdf = is_array($data) && is_string($data['pdf'] ?? null) ? base64_decode($data['pdf'], true) : false;
        if ($pdf === false) {
            return null;
        }

        return ['pdf' => $pdf, 'tracking_code' => is_string($data['tracking_code'] ?? null) ? $data['tracking_code'] : null];
    }

    private static function stored(Shipment $shipment): ?string
    {
        if ($shipment->label_pdf === null || $shipment->label_pdf === '') {
            return null;
        }
        try {
            $pdf = base64_decode(Crypt::decryptString($shipment->label_pdf), true);
        } catch (DecryptException) {
            return null;
        }

        return $pdf === false ? null : $pdf;
    }

    /** Weight of what went in the shipment, from the weight of the articles (0 = unknown). */
    private function grams(PickOrder $order, string $shipmentId): int
    {
        $pieces = [];
        foreach (ShipmentLine::query()->select(['web_order_line_id', 'qty'])->where('shipment_id', $shipmentId)->get() as $shipmentLine) {
            $pieces[$shipmentLine->web_order_line_id] = $shipmentLine->qty;
        }
        $articleIds = [];
        foreach ($order->lines as $line) {
            if ($line->articleId !== null && isset($pieces[$line->id])) {
                $articleIds[] = $line->articleId;
            }
        }
        $weights = [];
        foreach ($this->articles->orderable(ids: $articleIds) as $article) {
            $weights[$article['id']] = $article['weight_grams'] ?? 0;
        }
        $grams = 0;
        foreach ($order->lines as $line) {
            if ($line->articleId !== null && isset($pieces[$line->id])) {
                $grams += $pieces[$line->id] * $line->stockPer * ($weights[$line->articleId] ?? 0);
            }
        }

        return $grams;
    }
}
