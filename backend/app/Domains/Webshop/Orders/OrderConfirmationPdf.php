<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Quotes\DocumentKind;
use App\Domains\Quotes\Quote;
use App\Domains\Settings\DocumentFrames;
use App\Domains\Settings\FramedDocument;

/**
 * The order confirmation of a sales order as PDF (TAK-0144), attached to the confirmation mail of an order that did not
 * come from the shop (a manual order or an order from a quote). Customer, delivery address, order number and date,
 * "Uw offerte" when the order came from a quote, the lines and the totals per VAT rate. A business order shows prices
 * excl. VAT, a private one incl. VAT, as on the order screen. Header and footer come from Beheer > Documentopmaak.
 */
final class OrderConfirmationPdf
{
    private const string INK = '#1d2733';

    public function __construct(private readonly DocumentFrames $frames) {}

    /** The file name of the attachment. */
    public static function fileName(WebOrder $order): string
    {
        return 'Orderbevestiging-'.preg_replace('/[^0-9A-Za-z._-]/', '-', $order->number).'.pdf';
    }

    public function render(WebOrder $order): string
    {
        $document = $this->frames->make('Orderbevestiging '.$order->number, DocumentKind::find('web_orders', $order->id));
        $pdf = $document->pdf;
        $palette = $document->palette;
        $left = FramedDocument::MARGIN;
        $right = $document->rightEdge();
        $top = $document->newPage();
        $excl = $order->prices_excl;

        // Customer and order details side by side.
        $billing = $order->billing_address ?? $order->address;
        $pdf->text('Orderbevestiging aan', $left, $top, 8, false, $palette['muted']);
        $company = self::field($billing, 'company');
        $pdf->text($company !== '' ? $company : $order->name, $left, $top + 12, 10.5, true);
        $recipient = array_values(array_filter([
            $company !== '' ? 't.a.v. '.$order->name : '',
            trim(self::field($billing, 'street').' '.self::field($billing, 'house_number')),
            trim(self::field($billing, 'postcode').' '.self::field($billing, 'city')),
        ], static fn (string $line): bool => $line !== ''));
        foreach ($recipient as $index => $line) {
            $pdf->text($line, $left, $top + 26 + $index * 12.5, 9.5);
        }
        $info = [['Ordernummer', $order->number], ['Datum', ($order->created_at ?? now())->setTimezone('Europe/Amsterdam')->format('j-n-Y')]];
        $quoteNumber = $order->quote_id === null ? null : Quote::query()->whereKey($order->quote_id)->value('number');
        if (is_string($quoteNumber) && $quoteNumber !== '') {
            $info[] = ['Uw offerte', $quoteNumber];
        }
        $info[] = ['Betaling', $order->isPrepaidSale() ? ($order->pay_status === WebOrder::PAY_PAID ? 'Vooraf betaald' : 'Vooraf betalen') : ($order->payment_method === WebOrder::ONLINE ? 'Online' : 'Op rekening')];
        if ($order->vat_shifted && $order->vat_number !== null) {
            $info[] = ['Uw btw-nummer', $order->vat_number];
        }
        $infoY = $top;
        foreach ($info as [$label, $value]) {
            $pdf->text($label, 330, $infoY, 9, false, $palette['muted']);
            $pdf->text($value, 422, $infoY, 9.5, true);
            $infoY += 13;
        }
        $top = max($top + 26 + count($recipient) * 12.5, $infoY) + 14;

        $pdf->text('Orderbevestiging '.$order->number, $left, $top, 18, true, $palette['navy']);
        $top += 30;
        if ($order->billing_address !== null) {
            $delivery = array_values(array_filter([
                self::field($order->address, 'company') !== '' ? self::field($order->address, 'company') : self::field($order->address, 'name'),
                trim(self::field($order->address, 'street').' '.self::field($order->address, 'house_number')),
                trim(self::field($order->address, 'postcode').' '.self::field($order->address, 'city')),
            ], static fn (string $line): bool => $line !== ''));
            $pdf->text('Afleveradres', $left, $top, 8, false, $palette['muted']);
            foreach ($delivery as $index => $line) {
                $pdf->text($line, $left, $top + 12 + $index * 12.5, 9.5, $index === 0);
            }
            $top += 20 + count($delivery) * 12.5;
        }

        $columns = ['qty' => $left + 34, 'name' => $left + 46, 'price' => 470.0, 'amount' => $right - 4];
        $nameWidth = 400 - $columns['name'];
        $head = static function () use ($pdf, $palette, $left, $right, $columns, $excl, &$top): void {
            $pdf->rect($left, $top, $right - $left, 18, fill: $palette['greenSoft']);
            $pdf->text('Aantal', $columns['qty'], $top + 5, 8.5, true, $palette['navy'], 'right');
            $pdf->text('Omschrijving', $columns['name'], $top + 5, 8.5, true, $palette['navy']);
            $pdf->text($excl ? 'Prijs excl.' : 'Prijs', $columns['price'], $top + 5, 8.5, true, $palette['navy'], 'right');
            $pdf->text($excl ? 'Bedrag excl.' : 'Bedrag', $columns['amount'], $top + 5, 8.5, true, $palette['navy'], 'right');
            $top += 22;
        };
        $head();
        $lines = WebOrderLine::query()->select(WebOrderLine::COLUMNS)->where('web_order_id', $order->id)->orderBy('position')->get();
        foreach ($lines as $line) {
            $description = $pdf->wrap(trim(($line->code !== '' ? $line->code.' ' : '').$line->name), $nameWidth, 9);
            $rowHeight = count($description) * 11.5 + 5;
            if ($top + $rowHeight > $document->bottom()) {
                $top = $document->newPage();
                $head();
            }
            $pdf->text((string) $line->qty, $columns['qty'], $top, 9, false, self::INK, 'right');
            foreach ($description as $index => $entry) {
                $pdf->text($entry, $columns['name'], $top + $index * 11.5, 9);
            }
            $pdf->text(self::money($excl ? $line->unit_excl_cents : $line->unit_incl_cents), $columns['price'], $top, 9, false, self::INK, 'right');
            $pdf->text(self::money($excl ? $line->line_excl_cents : $line->line_incl_cents), $columns['amount'], $top, 9, false, self::INK, 'right');
            $top += $rowHeight;
            $pdf->line($left, $top - 3, $right, $top - 3, $palette['line'], 0.4);
        }
        $totals = [];
        if ($order->shipping_excl_cents > 0) {
            $totals[] = ['Verzendkosten', self::money($excl ? $order->shipping_excl_cents : $order->shipping_excl_cents + $order->shipping_vat_cents), false];
        }
        $totals[] = ['Totaal excl. btw', self::money($order->excl_cents), false];
        foreach ($order->vat_shifted ? [] : ManualOrders::vatRows($order, array_values($lines->all())) as $row) {
            // The VAT on the shipping has its own row below.
            $shipping = $row['rate'] === WebOrder::SHIPPING_VAT_RATE;
            $vat = $row['vat_cents'] - ($shipping ? $order->shipping_vat_cents : 0);
            if ($vat !== 0) {
                $totals[] = ['Btw '.$row['rate'].'% over '.self::money($row['excl_cents'] - ($shipping ? $order->shipping_excl_cents : 0)), self::money($vat), false];
            }
        }
        if ($order->shipping_vat_cents > 0) {
            $totals[] = ['Btw verzendkosten', self::money($order->shipping_vat_cents), false];
        }
        $totals[] = ['Totaal', self::money($order->total_incl_cents), true];
        if ($top + 20 + count($totals) * 15 > $document->bottom()) {
            $top = $document->newPage();
        }
        $top += 8;
        foreach ($totals as [$label, $value, $bold]) {
            $pdf->text($label, 330, $top, $bold ? 11 : 9.5, $bold);
            $pdf->text($value, $columns['amount'], $top, $bold ? 11 : 9.5, $bold, self::INK, 'right');
            $top += $bold ? 18 : 14;
        }
        $top += 8;
        $notes = [];
        if ($order->vat_shifted) {
            $notes[] = 'Btw verlegd naar afnemer'.($order->vat_number !== null ? ' (btw-nummer '.$order->vat_number.')' : '').'.';
        }
        if ($order->note !== null && trim($order->note) !== '') {
            $notes[] = trim($order->note);
        }
        foreach ($notes as $note) {
            foreach ($pdf->wrap($note, $right - $left, 9.5) as $noteLine) {
                if ($top + 12 > $document->bottom()) {
                    $top = $document->newPage();
                }
                $pdf->text($noteLine, $left, $top, 9.5);
                $top += 12.5;
            }
        }

        return $document->output(static fn (int $page, int $pages): string => 'Pagina '.$page.' van '.$pages);
    }

    /** An amount as "€ 1.234,56". */
    private static function money(int $cents): string
    {
        return ($cents < 0 ? '-' : '').'€ '.number_format(abs($cents) / 100, 2, ',', '.');
    }

    /**
     * @param  array<string, mixed>  $address
     */
    private static function field(array $address, string $key): string
    {
        return trim(is_scalar($address[$key] ?? null) ? (string) $address[$key] : '');
    }
}
