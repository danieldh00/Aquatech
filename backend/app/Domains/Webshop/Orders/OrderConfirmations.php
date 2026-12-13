<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Mail\MailAccount;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The confirmation mail of a webshop order (ADR 0048): on account at placing, online once it is paid. Through the
 * queue (ADR 0019), after the commit. Without mail settings nothing is queued (it would only fail in the queue).
 */
final class OrderConfirmations
{
    public function __construct(private readonly ShopAddress $shop, private readonly MailAccount $mail) {}

    public function send(string $orderId, bool $paid): void
    {
        // A confirmation never blocks an order or a payment: a failure here is logged and the order stands.
        try {
            $this->queue($orderId, $paid);
        } catch (Throwable $exception) {
            Log::error('Webshop confirmation not queued', ['order' => $orderId, 'error' => $exception::class]);
        }
    }

    private function queue(string $orderId, bool $paid): void
    {
        if ($this->mail->source() === 'none') {
            Log::warning('Webshop confirmation not sent: mail is not set up', ['order' => $orderId]);

            return;
        }
        $order = WebOrder::query()->select([...WebOrder::COLUMNS, 'guest_token_sealed'])->whereKey($orderId)->first();
        if ($order === null) {
            return;
        }
        $lines = WebOrderLine::query()->select(['name', 'qty', 'unit', 'line_incl_cents'])
            ->where('web_order_id', $order->id)->orderBy('position')->get();

        Mail::to($order->email)->queue(new OrderConfirmationMail(
            number: $order->number,
            name: $order->name,
            paid: $paid,
            lines: array_values($lines->map(fn (WebOrderLine $line): array => ['name' => $line->name, 'qty' => $line->qty, 'unit' => $line->unit, 'incl_cents' => $line->line_incl_cents])->all()),
            shippingInclCents: $order->shipping_excl_cents + $order->shipping_vat_cents,
            totalInclCents: $order->total_incl_cents,
            url: $this->pageLink($order),
            vatShiftedNumber: $order->vat_shifted ? (string) $order->vat_number : null,
        ));
    }

    /** The order page of the shop; for a guest with its token, so the link works in another browser. */
    public function pageLink(WebOrder $order): ?string
    {
        $base = $this->shop->base();
        if ($base === null) {
            return null;
        }
        $page = $base.'bestelling/'.$order->id.'/';
        if ($order->customer_id !== null) {
            return $page;
        }
        try {
            return $order->guest_token_sealed === null ? null : $page.'?k='.rawurlencode(Crypt::decryptString($order->guest_token_sealed));
        } catch (DecryptException) {
            return null;
        }
    }
}
