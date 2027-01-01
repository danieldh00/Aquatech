<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Mail\MailAccount;
use App\Domains\Orderpick\Shipments;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Webshop\DeliveryTerms;
use App\Domains\Webshop\IncomingDeliveries;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends the shipping mail of each shipment once (ADR 0059; every few minutes from the scheduler). A DPD shipment waits
 * for its label and track & trace code (at most two hours); other carriers and pickup go at once. Each mail is claimed
 * before it is queued, so two rounds never send it twice. Without mail settings nothing is claimed: the mail goes once
 * mail works, as long as the shipment is at most three days old. A dropshipping order also gets a short proof of
 * delivery at the address the customer gave for it (ADR 0093), never for pickup.
 */
final class ShipmentMails
{
    private const int BATCH = 50;

    public function __construct(
        private readonly MailAccount $mail,
        private readonly CompanyProfile $company,
        private readonly OrderConfirmations $confirmations,
        private readonly IncomingDeliveries $incoming,
        private readonly DeliveryTerms $terms,
    ) {}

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
        $order = WebOrder::query()->select(['id', 'number', 'name', 'email', 'status', 'customer_id', 'customer_group', 'shipping_method', 'dropshipping', 'dropship_proof_email', 'guest_token_sealed'])->find($shipment['web_order_id']);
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
        $orderLines = WebOrderLine::query()->select(['id', 'article_id', 'code', 'name', 'qty', 'line_excl_cents', 'line_incl_cents'])
            ->where('web_order_id', $order->id)->orderBy('position')->get();
        $shippedSoFar = Shipments::shippedPerLine(array_values(array_map(static fn (WebOrderLine $line): string => $line->id, $orderLines->all())));
        $shipped = [];
        $backorder = [];
        foreach ($orderLines as $line) {
            if (isset($shipment['lines'][$line->id])) {
                $shipped[] = ['qty' => $shipment['lines'][$line->id], 'name' => $line->name, 'code' => $line->code];
            }
            $left = max(0, $line->qty - ($shippedSoFar[$line->id] ?? 0));
            if ($left > 0) {
                $backorder[] = ['qty' => $left, 'name' => $line->name, 'code' => $line->code, 'article_id' => $line->article_id];
            }
        }
        $expected = $backorder === [] ? [] : $this->incoming->expectedOn(array_values(array_filter(array_column($backorder, 'article_id'), 'is_string')), true);
        $leads = $backorder === [] ? [] : $this->terms->leadSentences(array_values(array_filter(array_column($backorder, 'article_id'), 'is_string')));
        $pickup = $shipment['carrier'] === 'ophalen';
        $tracking = $pickup ? null : $shipment['tracking_code'];
        $profile = $this->company->get();
        $replyTo = filter_var($profile['email'], FILTER_VALIDATE_EMAIL) !== false ? $profile['email'] : null;
        $text = ShipmentText::customer([
            'number' => $order->number,
            'name' => $order->name,
            'carrier' => $shipment['carrier'],
            'tracking_code' => $tracking,
            'tracking_url' => self::trackingUrl($shipment['carrier'], $tracking),
            'partial' => $backorder !== [],
            'only_shipment' => $backorder === [] && $shipment['number'] === 1,
            'business' => $order->customer_group === 'zakelijk',
            'order_lines' => array_map(static fn (WebOrderLine $line): array => [
                'code' => $line->code, 'name' => $line->name, 'qty' => $line->qty, 'line_excl_cents' => $line->line_excl_cents, 'line_incl_cents' => $line->line_incl_cents,
            ], array_values($orderLines->all())),
            'shipped' => $shipped,
            'backorder' => array_map(static fn (array $line): array => [
                'qty' => $line['qty'], 'name' => $line['name'], 'code' => $line['code'], 'expected' => is_string($line['article_id']) ? ($expected[$line['article_id']] ?? null) : null,
                'lead' => is_string($line['article_id']) ? ($leads[$line['article_id']] ?? null) : null,
            ], $backorder),
            'pickup_address' => $profile['address'],
            // As in the old shop: the personal link only for a guest; an account logs in.
            'link' => $order->customer_id === null ? $this->confirmations->pageLink($order) : null,
        ]);
        Mail::to($order->email)->queue(new ShipmentMail(
            number: $order->number,
            pickup: $pickup,
            complete: $backorder === [],
            trackingCode: $tracking,
            mailSubject: $text['subject'],
            paragraphs: $text['paragraphs'],
            replyAddress: $replyTo,
        ));
        $proof = $order->dropship_proof_email;
        if ($order->dropshipping && $shipment['carrier'] !== 'ophalen' && is_string($proof) && $proof !== '' && strcasecmp($proof, $order->email) !== 0) {
            $code = $shipment['tracking_code'];
            Mail::to($proof)->queue(new ShipmentProofMail($order->number, $code, self::trackingUrl($shipment['carrier'], $code)));
        }
    }
}
