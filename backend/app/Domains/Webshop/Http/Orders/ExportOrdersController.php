<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Orderpick\Shipment;
use App\Domains\Quotes\DocumentKind;
use App\Domains\Team\SensitiveData;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Response;

/**
 * GET /api/webshop/orders.xlsx: the orders of the list (same search and status, no paging, at most 5000; a last
 * row says so when there are more) as Excel with a sheet of orders and a sheet of order lines. Amounts in euros.
 */
final class ExportOrdersController
{
    public const int LIMIT = 5000;

    private const array STATUS_LABELS = ['nieuw' => 'Nieuw', 'werkorder' => 'Via werkorder', 'verzonden' => 'Verzonden', 'geannuleerd' => 'Geannuleerd'];

    private const array SHIPPING_LABELS = ['dpd' => 'DPD', 'pallet' => 'Pallet', 'eigen' => 'Eigen transport', 'ophalen' => 'Afhalen'];

    /** @var list<string> */
    public const array ORDER_HEADER = [
        'Nummer', 'Besteld', 'Status', 'Klant', 'Bedrijf', 'E-mail', 'Telefoon', 'Afleveradres', 'Postcode', 'Plaats', 'Factuuradres (indien afwijkend)',
        'Totaal excl. btw', 'Btw', 'Totaal incl. btw', 'Klantgroep', 'Btw-nummer', 'Btw verlegd', 'Verzending', 'Verzendkosten', 'Opmerking', 'Levertijd bij bestellen', 'Volgcode', 'Soort',
    ];

    public function __invoke(ListOrdersRequest $request, XlsxWriter $writer): Response
    {
        $orders = DocumentKind::select(ListOrdersController::filtered($request, WebOrder::query()->select(WebOrder::COLUMNS)), 'web_orders')
            ->with(['lines' => fn ($query) => $query->select(WebOrderLine::COLUMNS)->orderBy('position')])
            ->orderByDesc('created_at')->orderByDesc('number')->limit(self::LIMIT + 1)->get();
        $truncated = $orders->count() > self::LIMIT;
        $orders = $orders->take(self::LIMIT);

        // One query for the tracking codes of all shipments of these orders, never one per order.
        $codes = [];
        foreach (array_chunk($orders->pluck('id')->all(), 500) as $ids) {
            foreach (Shipment::query()->select(['web_order_id', 'tracking_code'])->whereIn('web_order_id', $ids)->whereNotNull('tracking_code')->orderBy('number')->get() as $shipment) {
                $codes[$shipment->web_order_id][] = $shipment->tracking_code;
            }
        }
        $orderRows = [];
        $lineRows = [];
        foreach ($orders as $order) {
            $address = $order->address;
            $billing = $order->billing_address;
            $orderRows[] = [
                $order->number,
                $order->created_at?->timezone('Europe/Amsterdam')->format('d-m-Y H:i') ?? '',
                self::STATUS_LABELS[$order->status] ?? $order->status,
                $order->name, $address['company'] ?? '', $order->email, $order->phone ?? '',
                trim(($address['street'] ?? '').' '.($address['house_number'] ?? '')), $address['postcode'] ?? '', $address['city'] ?? '',
                $billing === null ? '' : trim(($billing['street'] ?? '').' '.($billing['house_number'] ?? '').', '.($billing['postcode'] ?? '').' '.($billing['city'] ?? ''), ' ,'),
                $order->excl_cents / 100, $order->vat_cents / 100, $order->total_incl_cents / 100,
                $order->customer_group, $order->vat_number ?? '', $order->vat_shifted ? 'ja' : '',
                self::SHIPPING_LABELS[$order->shipping_method] ?? $order->shipping_method,
                ($order->shipping_excl_cents + ($order->vat_shifted ? 0 : $order->shipping_vat_cents)) / 100,
                $order->note ?? '', $order->eta['text'] ?? '', implode(', ', $codes[$order->id] ?? []), DocumentKind::of($order)['sales_kind_label'],
            ];
            foreach ($order->lines as $line) {
                $lineRows[] = [$order->number, $line->code, $line->name, $line->qty, $line->unit_excl_cents / 100, $line->vat_rate, $line->unit_incl_cents / 100, $line->line_incl_cents / 100];
            }
        }

        if ($truncated) {
            // On both sheets: a total of the lines would be too low as well.
            $notice = 'Let op: alleen de nieuwste '.self::LIMIT.' bestellingen staan in dit bestand. Zoek of kies een status om te beperken.';
            $orderRows[] = [$notice];
            $lineRows[] = [$notice];
        }

        $sheets = [
            ['name' => 'Bestellingen', 'header' => self::ORDER_HEADER, 'rows' => $orderRows],
            ['name' => 'Regels', 'header' => ['Nummer', 'Artikelnummer', 'Omschrijving', 'Aantal', 'Prijs excl. btw', 'Btw %', 'Prijs incl. btw', 'Totaal incl. btw'], 'rows' => $lineRows],
        ];

        return new Response($writer->build(SensitiveData::sheets($sheets, [
            SensitiveData::PROJECT => ['Totaal excl. btw', 'Btw', 'Totaal incl. btw', 'Verzendkosten', 'Prijs excl. btw', 'Prijs incl. btw'],
            SensitiveData::CONTACT => ['E-mail', 'Telefoon'],
        ], $request->user())), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="webshop-bestellingen_'.now('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
