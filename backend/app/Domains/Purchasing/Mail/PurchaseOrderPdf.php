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
 * A purchase order as PDF for the supplier (Melding: TAK-0022, ADR 0128), in the language of the supplier (Dutch,
 * English or German, PurchaseOrderLanguage): supplier, order details, the
 * delivery address of an order for a customer, the lines with the article number of the supplier and the price, the
 * total and the notes. Header and footer come from Beheer > Documentopmaak.
 */
final class PurchaseOrderPdf
{
    public function __construct(private readonly DocumentFrames $frames, private readonly SupplierDirectory $suppliers) {}

    /** The file name of the attachment and the download, in the language of the supplier. */
    public function fileName(PurchaseOrder $order): string
    {
        $title = str_replace(' ', '-', PurchaseOrderLanguage::text($this->language($order), 'purchase_order'));

        return $title.'-'.preg_replace('/[^0-9A-Za-z._-]/', '-', $order->number).'.pdf';
    }

    /** The language of the documents for the supplier of the order. */
    public function language(PurchaseOrder $order): string
    {
        $supplier = $this->suppliers->contact($order->supplier_id);

        return PurchaseOrderLanguage::of($supplier['language'] ?? null, $supplier['country'] ?? null);
    }

    public function render(PurchaseOrder $order): string
    {
        $supplier = $this->suppliers->contact($order->supplier_id);
        $language = PurchaseOrderLanguage::of($supplier['language'] ?? null, $supplier['country'] ?? null);
        $word = static fn (string $key): string => PurchaseOrderLanguage::text($language, $key);
        $document = $this->frames->make($word('purchase_order').' '.$order->number);
        $pdf = $document->pdf;
        $palette = $document->palette;
        $left = FramedDocument::MARGIN;
        $right = $document->rightEdge();
        $top = $document->newPage();

        // Supplier and order details side by side.
        $pdf->text($word('to'), $left, $top, 8, false, $palette['muted']);
        $pdf->text($supplier['name'] ?? '', $left, $top + 12, 10.5, true);
        if (($supplier['contact_name'] ?? '') !== '') {
            $pdf->text($word('attn').' '.$supplier['contact_name'], $left, $top + 25, 9.5);
        }
        // The address of the supplier under the name and contact (Melding: TAK-0107); empty parts leave no empty line.
        $country = strtoupper(trim((string) ($supplier['country'] ?? '')));
        $addressLines = array_values(array_filter([
            trim((string) ($supplier['address'] ?? '')),
            trim(($supplier['postal_code'] ?? '').' '.($supplier['city'] ?? '')),
            in_array($country, ['', 'NL'], true) ? '' : $country,
        ], static fn (string $part): bool => $part !== ''));
        $addressTop = $top + (($supplier['contact_name'] ?? '') !== '' ? 38 : 25);
        foreach ($addressLines as $index => $addressLine) {
            $pdf->text($addressLine, $left, $addressTop + $index * 12.5, 9.5);
        }
        $info = [[$word('order_number'), $order->number], [$word('date'), PurchaseOrderLanguage::day(($order->ordered_at ?? $order->created_at ?? now())->setTimezone('Europe/Amsterdam')->toDateString(), $language)]];
        if ($order->expected_on !== null) {
            $info[] = [$word('requested_delivery'), PurchaseOrderLanguage::day($order->expected_on->toDateString(), $language)];
        }
        if ($order->supplier_reference !== '') {
            $info[] = [$word('your_reference'), $order->supplier_reference];
        }
        if (($supplier['customer_no'] ?? '') !== '') {
            $info[] = [$word('our_customer_no'), $supplier['customer_no']];
        }
        $infoY = $top;
        foreach ($info as [$label, $value]) {
            $pdf->text($label, 330, $infoY, 9, false, $palette['muted']);
            $pdf->text($value, 422, $infoY, 9.5, true);
            $infoY += 13;
        }
        $top = max($top + (($supplier['contact_name'] ?? '') !== '' ? 38 : 25) + count($addressLines) * 12.5, $infoY) + 14;

        $pdf->text($word('purchase_order').' '.$order->number, $left, $top, 18, true, $palette['navy']);
        $top += 30;
        $delivery = DeliveryAddress::lines($order->delivery_to);
        if ($delivery !== []) {
            $pdf->text($word('delivery_address'), $left, $top, 8, false, $palette['muted']);
            foreach (array_slice($delivery, 0, 6) as $index => $line) {
                $pdf->text($line, $left, $top + 12 + $index * 12.5, 9.5, $index === 0);
            }
            $top += 20 + count(array_slice($delivery, 0, 6)) * 12.5;
        }

        $columns = ['sku' => $left + 4, 'name' => $left + 96, 'qty' => 425.0, 'price' => 490.0, 'amount' => $right - 4];
        $nameWidth = 360 - $columns['name'];
        $head = static function () use ($pdf, $palette, $left, $right, $columns, $word, &$top): void {
            $pdf->rect($left, $top, $right - $left, 18, fill: $palette['greenSoft']);
            $pdf->text($word('your_item_no'), $columns['sku'], $top + 5, 8.5, true, $palette['navy']);
            $pdf->text($word('description'), $columns['name'], $top + 5, 8.5, true, $palette['navy']);
            foreach (['qty' => $word('qty'), 'price' => $word('price'), 'amount' => $word('amount')] as $column => $label) {
                $pdf->text($label, $columns[$column], $top + 5, 8.5, true, $palette['navy'], 'right');
            }
            $top += 22;
        };
        $head();
        $total = 0;
        $unpriced = false;
        /** @var PurchaseOrderLine $line */
        foreach ($order->lines()->get() as $line) {
            // A purchase pack (Melding: TAK-0030) is ordered in packs at the pack price; the pieces per pack follow the name.
            $packCount = $line->packCountUnits();
            $packNote = $packCount === null ? '' : ', '.($line->pack_qty ?? 0).($line->unit !== '' ? ' '.PurchaseOrderLanguage::unit($line->unit, $language) : '').' / '.PurchaseOrderLanguage::unit($line->pack_name, $language);
            $description = $pdf->wrap($line->name.' ('.($line->supplier_sku !== '' ? $line->supplier_sku : $line->code).')'.$packNote, $nameWidth, 9);
            // The product name at the manufacturer and the note for the manufacturer (Melding: TAK-0086), labelled in the language of the order.
            foreach (['product_name' => $line->supplier_product_name, 'note' => $line->supplier_note] as $key => $text) {
                if ($text !== '') {
                    $description = [...$description, ...$pdf->wrap($word($key).': '.$text, $nameWidth, 8.5)];
                }
            }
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
            $quantityText = $packCount === null
                ? PurchaseOrderLanguage::quantity($line->quantityUnits() / Quantity::SCALE, $language).($line->unit !== '' ? ' '.PurchaseOrderLanguage::unit($line->unit, $language) : '')
                : PurchaseOrderLanguage::quantity($packCount / Quantity::SCALE, $language).' '.PurchaseOrderLanguage::unit($line->pack_name, $language);
            $price = $line->unit_cost_cents === null ? null : $line->unit_cost_cents * ($packCount === null ? 1 : ($line->pack_qty ?? 1));
            $pdf->text($quantityText, $columns['qty'], $top, 9, false, '#1d2733', 'right');
            $pdf->text($price === null ? '' : PurchaseOrderLanguage::money($price, $language), $columns['price'], $top, 9, false, '#1d2733', 'right');
            $pdf->text($amount === null ? '' : PurchaseOrderLanguage::money($amount, $language), $columns['amount'], $top, 9, false, '#1d2733', 'right');
            $top += $rowHeight;
            $pdf->line($left, $top - 3, $right, $top - 3, $palette['line'], 0.4);
        }
        if ($top + 60 > $document->bottom()) {
            $top = $document->newPage();
        }
        $top += 8;
        $pdf->text($word('total'), 330, $top, 11, true);
        $pdf->text(PurchaseOrderLanguage::money($total, $language), $columns['amount'], $top, 11, true, '#1d2733', 'right');
        $top += 22;
        if ($unpriced) {
            $pdf->text($word('unpriced'), $left, $top, 8.5, false, $palette['muted']);
            $top += 16;
        }
        foreach ($order->notes !== '' ? $pdf->wrap($order->notes, $right - $left, 9.5) : [] as $noteLine) {
            if ($top + 12 > $document->bottom()) {
                $top = $document->newPage();
            }
            $pdf->text($noteLine, $left, $top, 9.5);
            $top += 12.5;
        }

        return $document->output(static fn (int $page, int $pages): string => PurchaseOrderLanguage::text($language, 'page', ['page' => $page, 'pages' => $pages]));
    }
}
