<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Mail\MailAccount;
use App\Domains\Orderpick\Shipments;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends the shipping mail of each shipment once (ADR 0059; every few minutes from the scheduler). A DPD shipment waits
 * for its label and track & trace code (at most two hours); other carriers and pickup go at once. Each mail is claimed
 * before it is queued, so two rounds never send it twice. Without mail settings nothing is claimed: the mail goes once
 * mail works, as long as the shipment is at most three days old. A dropshipping order also gets a short proof of
 * delivery at the address the customer gave for it (ADR 0083), never for pickup.
 */
final class ShipmentMails
{
    private const int BATCH = 50;

    public function __construct(private readonly MailAccount $mail) {}

    /** Public track & trace page of DPD for a parcel number (as in the old shop). */
    public static function trackingUrl(string $carrier, ?string $code): ?string
    {
        if ($carrier !== 'dpd' || $code === null || $code === '') {
            return null;
        }

        return 'https://tracking.dpd.de/status/nl_NL/parcel/'.rawurlencode($code);
    }

    /**
     * @return int the number of mails queued
     */
    public function send(): int
    {
        if ($this->mail->source() === 'none') {
            return 0;
        }
        $sent = 0;
        foreach (Shipments::awaitingMail(self::BATCH) as $shipment) {
            try {
                if ($this->queue($shipment)) {
                    $sent++;
                }
            } catch (Throwable $error) {
                Log::error('Shipping mail not queued', ['shipment' => $shipment['id'], 'error' => $error::class]);
            }
        }

        return $sent;
    }

    /**
     * @param  array{id: string, web_order_id: string, number: int, carrier: string, tracking_code: ?string, lines: array<string, int>}  $shipment
     */
    private function queue(array $shipment): bool
    {
        $order = WebOrder::query()->select(['id', 'number', 'name', 'email', 'status', 'shipping_method', 'dropshipping', 'dropship_proof_email'])->find($shipment['web_order_id']);
        if ($order === null || ! Shipments::claimMail($shipment['id'])) {
            return false;
        }
        try {
            $this->deliver($order, $shipment);
        } catch (Throwable $error) {
            Shipments::releaseMail($shipment['id']);

            throw $error;
        }

        return true;
    }

    /**
     * @param  array{id: string, web_order_id: string, number: int, carrier: string, tracking_code: ?string, lines: array<string, int>}  $shipment
     */
    private function deliver(WebOrder $order, array $shipment): void
    {
        $lines = [];
        foreach (WebOrderLine::query()->select(['id', 'name', 'unit'])->whereIn('id', array_keys($shipment['lines']))->orderBy('position')->get() as $line) {
            $lines[] = ['name' => $line->name, 'qty' => $shipment['lines'][$line->id], 'unit' => $line->unit];
        }
        $remaining = $this->remaining($order->id);
        Mail::to($order->email)->queue(new ShipmentMail(
            number: $order->number,
            name: $order->name,
            pickup: $shipment['carrier'] === 'ophalen',
            complete: $remaining === 0,
            lines: $lines,
            trackingCode: $shipment['carrier'] === 'dpd' ? $shipment['tracking_code'] : null,
            trackingUrl: self::trackingUrl($shipment['carrier'], $shipment['tracking_code']),
        ));
        $proof = $order->dropship_proof_email;
        if ($order->dropshipping && $shipment['carrier'] !== 'ophalen' && is_string($proof) && $proof !== '' && strcasecmp($proof, $order->email) !== 0) {
            $code = $shipment['carrier'] === 'dpd' ? $shipment['tracking_code'] : null;
            Mail::to($proof)->queue(new ShipmentProofMail($order->number, $code, self::trackingUrl($shipment['carrier'], $code)));
        }
    }

    /** Pieces of the order not shipped yet. */
    private function remaining(string $orderId): int
    {
        $lines = WebOrderLine::query()->select(['id', 'qty'])->where('web_order_id', $orderId)->get();
        $shipped = Shipments::shippedPerLine(array_values(array_map(static fn (WebOrderLine $line): string => $line->id, $lines->all())));
        $left = 0;
        foreach ($lines as $line) {
            $left += max(0, $line->qty - ($shipped[$line->id] ?? 0));
        }

        return $left;
    }
}
