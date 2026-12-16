<?php

namespace App\Domains\Purchasing\Shipments\Transport\Go;

use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use App\Domains\Webshop\SalesShipments\SalesShipment;
use App\Domains\Webshop\SalesShipments\SalesShipments;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The hourly status round of GO! Express (Melding: TAK-0035): every registered, not finished transport order asks GO!
 * for its last status, maps it to aangemeld, opgehaald, onderweg, afgeleverd or probleem and stores it. A sales
 * shipment follows: it gets the GO! track link and goes to onderweg or afgeleverd, which sends the customer mail of
 * that moment through the existing shipment mails. A refused login stops the round; another error skips one order.
 */
final class GoTracking
{
    /** Statuses after which GO! is no longer asked. */
    public const array FINAL = ['afgeleverd', 'geannuleerd'];

    /** Registered longer ago than this is no longer followed (a waybill GO! lost track of). */
    public const int MAX_DAYS = 30;

    /** At most this many orders per round, oldest check first. */
    public const int BATCH = 200;

    /**
     * Words in GO!'s status code or text per status, checked in this order. GO!'s exact codes are not documented
     * publicly, so the mapping reads Dutch, English and German words; an unknown status keeps its text as is. A word
     * matches only at the start of a word ("undelivered" is not "delivered"); a word of three letters or less only as a
     * whole word; a word after a negation ("not yet picked up") does not count, unless the negated phrase is listed.
     */
    private const array WORDS = [
        'probleem' => ['problem', 'exception', 'damage', 'beschadig', 'refused', 'geweigerd', 'undelivered', 'not delivered', 'not yet delivered', 'not picked up', 'niet afgeleverd', 'niet bezorgd', 'niet opgehaald', 'nog niet bezorgd', 'nog niet afgeleverd', 'onbestelbaar', 'nicht zugestellt', 'nicht abgeholt', 'noch nicht zugestellt', 'fehl', 'failed', 'mislukt'],
        'afgeleverd' => ['delivered', 'afgeleverd', 'bezorgd', 'zugestellt', 'pod'],
        'onderweg' => ['transit', 'onderweg', 'unterwegs', 'out for delivery', 'in bezorging', 'arrived', 'departed', 'hub'],
        'opgehaald' => ['picked up', 'pickup done', 'opgehaald', 'abgeholt', 'collected'],
    ];

    /** A negation right before a word: then that word does not set the status. */
    private const string NEGATION = '/(?<!\\p{L})(?:not|niet|nicht)(?:\\s+(?:yet|nog|noch))?\\s+$/u';

    public function __construct(private readonly GoSettings $settings, private readonly GoClient $client, private readonly SalesShipments $shipments) {}

    /**
     * One round. Returns the number of orders with a changed status, or null when the link is not ready.
     */
    public function poll(?CarbonImmutable $now = null): ?int
    {
        if (! $this->settings->ready()) {
            return null;
        }
        $now ??= CarbonImmutable::now();
        $orders = TransportOrder::query()
            ->where('carrier_reference', '!=', '')
            ->where('status', '!=', TransportOrder::CANCELLED)
            ->whereNotIn('carrier_status', self::FINAL)
            ->where('carrier_registered_at', '>=', $now->subDays(self::MAX_DAYS))
            ->orderByRaw('carrier_checked_at IS NOT NULL, carrier_checked_at')
            ->limit(self::BATCH)
            ->get();
        $changed = 0;
        foreach ($orders as $order) {
            try {
                $status = $this->client->status($order->carrier_reference);
            } catch (GoError $error) {
                Log::warning('GO! status could not be read', ['reference' => $order->carrier_reference, 'error' => $error->getMessage()]);
                if ($error->status === 401 || $error->status === 403 || $error->status === 0) {
                    break;
                }

                continue;
            }
            try {
                $changed += $this->apply($order, $status, $now) ? 1 : 0;
            } catch (Throwable $error) {
                // One failing order (a save or a queued mail) must not stop the round or block the orders behind it.
                report($error);
                TransportOrder::query()->whereKey($order->id)->update(['carrier_checked_at' => $now]);
            }
        }

        return $changed;
    }

    /**
     * Stores one status answer and lets the sales shipment follow. Returns whether the status changed.
     *
     * @param  array{code: string, text: string, at: string|null}|null  $status
     */
    public function apply(TransportOrder $order, ?array $status, CarbonImmutable $now): bool
    {
        $order->carrier_checked_at = $now;
        $mapped = $status === null ? null : self::map($status['code'].' '.$status['text']);
        $changed = $mapped !== null && $mapped !== $order->carrier_status;
        if ($status !== null) {
            $text = trim($status['text'] !== '' ? $status['text'] : $status['code']);
            if ($text !== '') {
                $order->carrier_status_text = mb_substr($text, 0, 200);
            }
            if ($mapped !== null) {
                $order->carrier_status = $mapped;
            }
            if ($changed) {
                $at = $status['at'] === null ? null : rescue(static fn (): CarbonImmutable => CarbonImmutable::parse($status['at']), null, false);
                $order->carrier_status_at = $at ?? $now;
            }
        }
        // One transaction: when the sales shipment cannot follow, the status is not stored either, so the next round
        // tries again instead of skipping a final status whose shipment never moved.
        DB::transaction(function () use ($order): void {
            $order->save();
            $this->follow($order);
        });

        return $changed;
    }

    /** The status for a GO! code or text, or null when no word matches. */
    public static function map(string $text): ?string
    {
        $lower = mb_strtolower($text);
        foreach (self::WORDS as $status => $words) {
            foreach ($words as $word) {
                $end = mb_strlen($word) <= 3 ? '(?!\p{L})' : '';
                if (preg_match_all('/(?<!\p{L})'.preg_quote($word, '/').$end.'/u', $lower, $hits, PREG_OFFSET_CAPTURE) < 1) {
                    continue;
                }
                foreach ($hits[0] as [, $offset]) {
                    $before = substr($lower, 0, $offset);
                    // "nog"/"noch" alone means "still" ("Nog onderweg"); only before a negated word ("nog niet afgeleverd") it negates.
                    $stillNot = preg_match('/^(?:niet|nicht)\\b/u', $word) === 1 && preg_match('/(?<!\\p{L})(?:nog|noch)\\s+$/u', $before) === 1;
                    if (! $stillNot && preg_match(self::NEGATION, $before) !== 1) {
                        return $status;
                    }
                }
            }
        }

        return null;
    }

    /**
     * The sales shipment of the order: the GO! track link when it has none, onderweg after pickup and afgeleverd at
     * delivery (the shipment mails of those moments go out through `SalesShipments::update`).
     */
    private function follow(TransportOrder $order): void
    {
        if ($order->sales_shipment_id === null) {
            return;
        }
        $shipment = SalesShipment::query()->find($order->sales_shipment_id);
        if ($shipment === null || in_array($shipment->status, [SalesShipment::DELIVERED, SalesShipment::CANCELLED], true)) {
            return;
        }
        $input = [];
        if ($shipment->tracking_url === '') {
            $input['tracking_url'] = GoShipments::trackingUrl($order->carrier_reference);
        }
        if ($order->carrier_status === 'afgeleverd') {
            $input['status'] = SalesShipment::DELIVERED;
        } elseif (in_array($order->carrier_status, ['opgehaald', 'onderweg'], true) && $shipment->status === SalesShipment::PLANNED) {
            $input['status'] = SalesShipment::UNDERWAY;
        }
        if ($input !== []) {
            $this->shipments->update($shipment, $input);
        }
    }
}
