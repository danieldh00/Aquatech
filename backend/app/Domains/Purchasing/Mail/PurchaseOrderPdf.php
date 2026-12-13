<?php

namespace App\Domains\Purchasing\Mail;

use App\Domains\Purchasing\CustomerOrders\DeliveryAddress;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderLine;
use App\Domains\Purchasing\Quantity;
use App\Domains\Settings\DocumentFrames;
use App\Domains\Settings\FramedDocument;
use App\Domains\Suppliers\SupplierDirectory;

/**
 * A purchase order as PDF for the supplier (Melding: TAK-0022, ADR 0128), in Dutch: supplier, order details, the
 * delivery address of an order for a customer, the lines with the article number of the supplier and the price, the
 * total and the notes. Header and footer come from Beheer > Documentopmaak.
 */
final class PurchaseOrderPdf
{
    public function __construct(private readonly DocumentFrames $frames, private readonly SupplierDirectory $suppliers) {}

    /** The file name of the attachment and the download. */
    public static function fileName(PurchaseOrder $order): string
    {
        return 'Inkooporder-'.preg_replace('/[^0-9A-Za-z._-]/', '-', $order->number).'.pdf';
    }

    public function render(PurchaseOrder $order): string
    {
        $document = $this->frames->make('Inkooporder '.$order->number);
        $pdf = $document->pdf;
        $palette = $document->palette;
        $left = FramedDocument::MARGIN;
        $right = $document->rightEdge();
        $top = $document->newPage();
        $supplier = $this->suppliers->contact($order->supplier_id);

        // Supplier and order details side by side.
        $pdf->text('Aan', $left, $top, 8, false, $palette['muted']);
        $pdf->text($supplier['name'] ?? '', $left, $top + 12, 10.5, true);
        if (($supplier['contact_name'] ?? '') !== '') {
            $pdf->text('t.a.v. '.$supplier['contact_name'], $left, $top + 25, 9.5);
        }
        $info = [['Ordernummer', $order->number], ['Datum', self::day(($order->ordered_at ?? $order->created_at ?? now())->setTimezone('Europe/Amsterdam')->toDateString())]];
        if ($order->expected_on !== null) {
            $info[] = ['Gewenste levering', self::day($order->expected_on->toDateString())];
        }
        if ($order->supplier_reference !== '') {
            $info[] = ['Uw referentie', $order->supplier_reference];
        }
        if (($supplier['customer_no'] ?? '') !== '') {
            $info[] = ['Ons klantnummer', $supplier['customer_no']];
        }
        $infoY = $top;
        foreach ($info as [$label, $value]) {
            $pdf->text($label, 330, $infoY, 9, false, $palette['muted']);
            $pdf->text($value, 422, $infoY, 9.5, true);
            $infoY += 13;
        }
        $top = max($top + 44, $infoY) + 14;

        $pdf->text('Inkooporder '.$order->number, $left, $top, 18, true, $palette['navy']);
        $top += 30;
        $delivery = DeliveryAddress::lines($order->delivery_to);
        if ($delivery !== []) {
            $pdf->text('Afleveradres', $left, $top, 8, false, $palette['muted']);
            foreach (array_slice($delivery, 0, 6) as $index => $line) {
                $pdf->text($line, $left, $top + 12 + $index * 12.5, 9.5, $index === 0);
            }
            $top += 20 + count(array_slice($delivery, 0, 6)) * 12.5;
        }

        $columns = ['sku' => $left + 4, 'name' => $left + 96, 'qty' => 425.0, 'price' => 490.0, 'amount' => $right - 4];
        $nameWidth = 360 - $columns['name'];
        $head = static function () use ($pdf, $palette, $left, $right, $columns, &$top): void {
            $pdf->rect($left, $top, $right - $left, 18, fill: $palette['greenSoft']);
            $pdf->text('Uw art.nr.', $columns['sku'], $top + 5, 8.5, true, $palette['navy']);
            $pdf->text('Omschrijving', $columns['name'], $top + 5, 8.5, true, $palette['navy']);
            foreach (['qty' => 'Aantal', 'price' => 'Prijs', 'amount' => 'Bedrag'] as $column => $label) {
                $pdf->text($label, $columns[$column], $top + 5, 8.5, true, $palette['navy'], 'right');
            }
            $top += 22;
        };
        $head();
        $total = 0;
        $unpriced = false;
        /** @var PurchaseOrderLine $line */
        foreach ($order->lines()->get() as $line) {
            $description = $pdf->wrap($line->name.' ('.$line->code.')', $nameWidth, 9);
            $rowHeight = count($description) * 11.5 + 5;
            if ($top + $rowHeight > $document->bottom()) {
                $top = $document->newPage();
                $head();
            }
            $amount = $line->unit_cost_cents === null ? null : Quantity::amountCents($line->quantityUnits(), $line->unit_cost_cents);
            if ($amount === null) {
                $unpriced = true;
            } else {
                $total += $amount;
            }
            $pdf->text($line->supplier_sku !== '' ? $line->supplier_sku : ($order->web_order_id !== null ? $line->code : ''), $columns['sku'], $top, 9);
            foreach ($description as $index => $entry) {
                $pdf->text($entry, $columns['name'], $top + $index * 11.5, 9);
            }
            $pdf->text(self::quantity($line->quantityUnits()).($line->unit !== '' ? ' '.$line->unit : ''), $columns['qty'], $top, 9, false, '#1d2733', 'right');
            $pdf->text($line->unit_cost_cents === null ? '' : self::money($line->unit_cost_cents), $columns['price'], $top, 9, false, '#1d2733', 'right');
            $pdf->text($amount === null ? '' : self::money($amount), $columns['amount'], $top, 9, false, '#1d2733', 'right');
            $top += $rowHeight;
            $pdf->line($left, $top - 3, $right, $top - 3, $palette['line'], 0.4);
        }
        if ($top + 60 > $document->bottom()) {
            $top = $document->newPage();
        }
        $top += 8;
        $pdf->text('Totaal excl. btw', 330, $top, 11, true);
        $pdf->text(self::money($total), $columns['amount'], $top, 11, true, '#1d2733', 'right');
        $top += 22;
        if ($unpriced) {
            $pdf->text('Regels zonder prijs: graag uw actuele prijs vermelden op de orderbevestiging.', $left, $top, 8.5, false, $palette['muted']);
            $top += 16;
        }
        foreach ($order->notes !== '' ? $pdf->wrap($order->notes, $right - $left, 9.5) : [] as $noteLine) {
            if ($top + 12 > $document->bottom()) {
                $top = $document->newPage();
            }
            $pdf->text($noteLine, $left, $top, 9.5);
            $top += 12.5;
        }

        return $document->output();
    }

    /** A date as day-month-year ("5-3-2026"). */
    private static function day(string $iso): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $match) === 1 ? (int) $match[3].'-'.(int) $match[2].'-'.$match[1] : '';
    }

    /** Cents as euros in Dutch notation ("€ 12,50"). */
    private static function money(int $cents): string
    {
        return ($cents < 0 ? '-' : '').'€ '.number_format(abs($cents) / 100, 2, ',', '.');
    }

    /** A quantity in Dutch notation with at most three decimals ("2,5"). */
    private static function quantity(int $units): string
    {
        $text = rtrim(rtrim(number_format($units / Quantity::SCALE, 3, ',', ''), '0'), ',');

        return $text === '' ? '0' : $text;
    }
}
