<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Invoices\QuoteInvoices;
use App\Domains\Mail\MailAccount;
use App\Domains\Quotes\Quote;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Webshop\Returns\ReturnOptions;
use App\Domains\Webshop\Returns\Returns;
use App\Domains\Webshop\ShippingSettings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The confirmation mail of a webshop order (ADR 0048): on account at placing, online once it is paid, a prepaid sales
 * order at entering (with how to pay) and once more when its payment came in, with the text of
 * the old shop (OrderConfirmationText), plus the notice of the new order to the company address. Through the queue
 * (ADR 0019), after the commit. Without mail settings nothing is queued (it would only fail in the queue).
 *
 * @phpstan-import-type ConfirmedOrder from OrderConfirmationText
 */
final class OrderConfirmations
{
    public function __construct(
        private readonly ShopAddress $shop,
        private readonly MailAccount $mail,
        private readonly CompanyProfile $company,
        private readonly ShippingSettings $shipping,
        private readonly QuoteInvoices $quoteInvoices,
        private readonly ReturnOptions $returns,
    ) {}

    public function send(string $orderId, bool $paid): void
    {
        // A confirmation never blocks an order or a payment: a failure here is logged and the order stands.
        try {
            $this->queue($orderId, $paid);
        } catch (Throwable $exception) {
            Log::error('Webshop confirmation not queued', ['order' => $orderId, 'error' => $exception::class]);
        }
    }

    /**
     * The one mail after an acceptance of a quote (TAK-0040): the thanks for the acceptance followed by the order
     * confirmation of the order made from it, plus the notice to the company. Replaces the separate acceptance mail and
     * the separate order confirmation. `online` = the customer accepted online and the order followed by itself;
     * otherwise an employee converted the quote (TAK-0144).
     */
    public function sendForQuote(string $orderId, string $quoteNumber, bool $online = true): void
    {
        try {
            $this->queue($orderId, false, $quoteNumber, $online);
        } catch (Throwable $exception) {
            Log::error('Quote order confirmation not queued', ['order' => $orderId, 'error' => $exception::class]);
        }
    }

    private function queue(string $orderId, bool $paid, ?string $quoteNumber = null, bool $online = true): void
    {
        if ($this->mail->source() === 'none') {
            Log::warning('Webshop confirmation not sent: mail is not set up', ['order' => $orderId]);

            return;
        }
        $order = WebOrder::query()->select([...WebOrder::COLUMNS, 'guest_token_sealed'])->whereKey($orderId)->first();
        if ($order === null) {
            return;
        }
        $lines = WebOrderLine::query()->select(['code', 'name', 'qty', 'vat_rate', 'line_excl_cents', 'line_incl_cents'])
            ->where('web_order_id', $order->id)->orderBy('position')->get();
        $confirmed = $this->confirmed($order, array_values($lines->all()), $paid);
        $companyAddress = $this->company->get()['email'];
        $replyTo = filter_var($companyAddress, FILTER_VALIDATE_EMAIL) !== false ? $companyAddress : null;
        $customer = OrderConfirmationText::customer($confirmed);
        if ($quoteNumber !== null) {
            $customer['subject'] = 'Bedankt voor uw akkoord op offerte '.$quoteNumber.' - orderbevestiging '.$order->number;
            array_splice($customer['paragraphs'], 1, 0, ['Bedankt voor uw akkoord op offerte '.$quoteNumber.'. Hieronder vindt u de orderbevestiging van verkooporder '.$order->number.'.']);
        }
        // An order that did not come from the shop (manual or from a quote) gets the confirmation as PDF, the quote number
        // and the deposit invoices of the quote attached (TAK-0144); a webshop order stays as the old shop sent it.
        $fromShop = $order->source === WebOrder::SOURCE_SHOP;
        $orderQuoteNumber = $quoteNumber ?? ($order->quote_id === null ? null : Quote::query()->whereKey($order->quote_id)->value('number'));
        if (is_string($orderQuoteNumber) && $orderQuoteNumber !== '') {
            array_splice($customer['paragraphs'], $quoteNumber !== null ? 2 : 1, 0, ['Uw offerte: '.$orderQuoteNumber]);
        }
        $deposits = [];
        // Only with the first order of the quote: a later partial order would send the same deposit invoices again.
        $firstOfQuote = $order->quote_id !== null && WebOrder::query()->where('quote_id', $order->quote_id)->where('status', '!=', WebOrder::CANCELLED)
            ->orderBy('created_at')->orderBy('id')->value('id') === $order->id;
        foreach (! $fromShop && $firstOfQuote ? $this->quoteInvoices->forQuote((string) $order->quote_id) : [] as $invoice) {
            if ($invoice['deposit'] && ! $invoice['credited'] && $invoice['status'] !== 'concept') {
                $deposits[] = $invoice['id'];
            }
        }
        Mail::to($order->email)->queue(new OrderConfirmationMail(
            number: $order->number,
            paid: $paid,
            mailSubject: $customer['subject'],
            paragraphs: $customer['paragraphs'],
            url: $confirmed['link'],
            vatShiftedNumber: $order->vat_shifted ? (string) $order->vat_number : null,
            replyAddress: $replyTo,
            pdfOrderId: $fromShop ? null : $order->id,
            depositInvoiceIds: $deposits,
        ));
        if ($replyTo !== null) {
            $notice = OrderConfirmationText::company($confirmed);
            if ($quoteNumber !== null) {
                $notice['subject'] = $online ? 'Offerte '.$quoteNumber.' geaccepteerd, verkooporder '.$order->number.' aangemaakt' : 'Offerte '.$quoteNumber.' omgezet naar verkooporder '.$order->number;
                array_unshift($notice['paragraphs'], $online ? 'Offerte '.$quoteNumber.' is online geaccepteerd en verkooporder '.$order->number.' is aangemaakt.' : 'Offerte '.$quoteNumber.' is omgezet naar verkooporder '.$order->number.'.');
            }
            Mail::to($replyTo)->queue(new OrderNoticeMail($order->number, $notice['subject'], $notice['paragraphs']));
        }
    }

    /**
     * The order in the shape of the confirmation text. The personal link goes only to a guest (an account logs in), as
     * in the old shop; the VAT per rate comes from the lines and the shipping cost.
     *
     * @param  list<WebOrderLine>  $lines
     * @return ConfirmedOrder
     */
    private function confirmed(WebOrder $order, array $lines, bool $paid): array
    {
        $rates = [];
        foreach ($lines as $line) {
            $rates[$line->vat_rate] ??= ['rate' => $line->vat_rate, 'excl_cents' => 0, 'vat_cents' => 0];
            $rates[$line->vat_rate]['excl_cents'] += $line->line_excl_cents;
            $rates[$line->vat_rate]['vat_cents'] += $line->line_incl_cents - $line->line_excl_cents;
        }
        if ($order->shipping_excl_cents > 0) {
            $rate = $order->vat_shifted ? 0 : 21;
            $rates[$rate] ??= ['rate' => $rate, 'excl_cents' => 0, 'vat_cents' => 0];
            $rates[$rate]['excl_cents'] += $order->shipping_excl_cents;
            $rates[$rate]['vat_cents'] += $order->shipping_vat_cents;
        }
        krsort($rates);
        $config = $this->shipping->config();
        $label = $order->shipping_method === 'ophalen' ? $config['pickup']['label'] : ($config['carriers'][$order->shipping_method]['label'] ?? $order->shipping_method);
        $address = $order->address ?? [];

        return [
            'number' => $order->number,
            'name' => $order->name,
            'company' => trim((string) ($address['company'] ?? '')),
            'email' => $order->email,
            'paid' => $paid,
            'business' => $order->customer_group === 'zakelijk',
            'vat_shifted' => $order->vat_shifted,
            'vat_number' => $order->vat_number,
            'lines' => array_map(static fn (WebOrderLine $line): array => [
                'code' => $line->code, 'name' => $line->name, 'qty' => $line->qty, 'line_excl_cents' => $line->line_excl_cents, 'line_incl_cents' => $line->line_incl_cents,
            ], $lines),
            'total_incl_cents' => $order->total_incl_cents,
            'by_rate' => array_values($rates),
            'shipping' => ['method' => $order->shipping_method, 'label' => $label, 'excl_cents' => $order->shipping_excl_cents, 'incl_cents' => $order->shipping_excl_cents + $order->shipping_vat_cents],
            'address' => self::place($address),
            'billing_address' => $order->billing_address !== null ? self::place($order->billing_address) : null,
            'note' => $order->note,
            'link' => $order->customer_id === null ? $this->pageLink($order) : null,
            'eta' => $order->eta,
            'received' => $paid && ($order->isPrepaidSale() || $order->payment_registered_by !== null),
            // What was paid now: the deposit of the quote was paid before.
            'received_cents' => $paid && $order->isPrepaidSale() ? app(OrderAmountDue::class)->cents($order) : null,
            'prepay' => ! $paid && $order->isPrepaidSale() ? $this->prepay($order) : null,
            'cooling_off_days' => Returns::selfService($order) ? $this->returns->coolingOffDays() : null,
        ];
    }

    /**
     * How the customer pays a sales order up front (Melding: TAK-0371).
     *
     * @return array{amount_cents: int, transfer: string, page: string|null}
     */
    private function prepay(WebOrder $order): array
    {
        // Resolved here: what is due comes from the invoices, which lead back to placing (and confirming) orders.
        $how = app(PrepaymentInstructions::class)->of($order);

        return ['amount_cents' => $how['amount_cents'], 'transfer' => $how['transfer'], 'page' => $how['online'] ? $this->pageLink($order) : null];
    }

    /**
     * Street with house number, postcode and city of a stored address.
     *
     * @param  array<string, mixed>  $address
     * @return array{street: string, postcode: string, city: string}
     */
    private static function place(array $address): array
    {
        $text = static fn (string $key): string => trim(is_scalar($address[$key] ?? null) ? (string) $address[$key] : '');

        return ['street' => trim($text('street').' '.$text('house_number')), 'postcode' => $text('postcode'), 'city' => $text('city')];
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
