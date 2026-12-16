<?php

namespace App\Domains\Purchasing\Shipments\Transport;

use App\Domains\Purchasing\Mail\PurchaseOrderLanguage;
use App\Domains\Purchasing\Shipments\Shipment;
use App\Domains\Purchasing\Shipments\ShipmentSchedule;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Settings\DocumentFrames;
use App\Domains\Settings\FramedDocument;
use App\Domains\Suppliers\SupplierDirectory;

/**
 * A transport order as PDF for the carrier (Melding: TAK-0088), in Dutch: what is transported (format, weight, kind of
 * goods), where and when it is loaded, where and when it must be delivered (our warehouse unless set otherwise),
 * container number, bill of lading and the last pick-up day. Header and footer come from Beheer > Documentopmaak.
 */
final class TransportOrderPdf
{
    public function __construct(
        private readonly DocumentFrames $frames,
        private readonly SupplierDirectory $suppliers,
        private readonly ShipmentSchedule $schedule,
        private readonly CompanyProfile $profile,
    ) {}

    /** The file name of the attachment and the download. */
    public function fileName(TransportOrder $order): string
    {
        return 'Transportopdracht-'.preg_replace('/[^0-9A-Za-z._-]/', '-', $order->number).'.pdf';
    }

    public function render(TransportOrder $order): string
    {
        $shipment = Shipment::query()->findOrFail($order->shipment_id);
        $carrier = $this->suppliers->contact($order->supplier_id);
        $dates = $this->schedule->dates($shipment);
        $document = $this->frames->make('Transportopdracht '.$order->number);
        $pdf = $document->pdf;
        $palette = $document->palette;
        $left = FramedDocument::MARGIN;
        $right = $document->rightEdge();
        $top = $document->newPage();
        $day = static fn (?string $iso): string => $iso === null ? '' : PurchaseOrderLanguage::day($iso, 'nl');

        $pdf->text('Aan', $left, $top, 8, false, $palette['muted']);
        $pdf->text($carrier['name'] ?? '', $left, $top + 12, 10.5, true);
        if (($carrier['contact_name'] ?? '') !== '') {
            $pdf->text('t.a.v. '.$carrier['contact_name'], $left, $top + 25, 9.5);
        }
        $infoY = $top;
        foreach ([['Opdrachtnummer', $order->number], ['Datum', $day(now('Europe/Amsterdam')->toDateString())], ['Zending', $shipment->number]] as [$label, $value]) {
            $pdf->text($label, 330, $infoY, 9, false, $palette['muted']);
            $pdf->text($value, 422, $infoY, 9.5, true);
            $infoY += 13;
        }
        $top = max($top + 44, $infoY) + 14;
        $pdf->text('Transportopdracht '.$order->number, $left, $top, 18, true, $palette['navy']);
        $top += 30;

        $blocks = [
            'Opdracht' => array_filter([
                $order->service !== '' ? $order->service : null,
                'Formaat: '.self::typeLabel($shipment->transport_type),
                $shipment->expected_weight_kg !== null ? 'Gewicht: '.number_format($shipment->expected_weight_kg, 0, ',', '.').' kg' : null,
                $shipment->product_type !== '' ? 'Goederen: '.$shipment->product_type : null,
            ]),
            'Container en vervoer' => array_filter([
                $shipment->container_number !== '' ? 'Containernummer: '.$shipment->container_number : null,
                $shipment->bill_of_lading !== '' ? 'BL / waybill: '.$shipment->bill_of_lading : null,
                $shipment->shipping_line !== '' ? 'Rederij: '.$shipment->shipping_line : null,
                $shipment->vessel !== '' ? 'Schip: '.$shipment->vessel : null,
                $dates['arrival_on'] !== null ? ($dates['arrival_actual'] ? 'Aangekomen: ' : 'Verwachte aankomst: ').$day($dates['arrival_on']) : null,
                $dates['pickup_deadline_on'] !== null ? 'Uiterlijk ophalen: '.$day($dates['pickup_deadline_on']) : null,
            ]),
            'Laden' => array_filter([
                $order->pickup_location !== '' ? $order->pickup_location : ($shipment->discharge_port !== '' ? $shipment->discharge_port : null),
                $order->pickup_times !== '' ? 'Laadtijden: '.$order->pickup_times : null,
            ]),
            'Afleveren' => [
                ...array_slice($this->deliveryLines($order), 0, 6),
                ...($order->delivery_times !== '' ? ['Aflevertijden: '.$order->delivery_times] : []),
            ],
        ];
        foreach ($blocks as $title => $lines) {
            if ($lines === []) {
                continue;
            }
            if ($top + 20 + count($lines) * 12.5 > $document->bottom()) {
                $top = $document->newPage();
            }
            $pdf->rect($left, $top, $right - $left, 16, fill: $palette['greenSoft']);
            $pdf->text($title, $left + 4, $top + 4, 8.5, true, $palette['navy']);
            $top += 22;
            foreach ($lines as $line) {
                foreach ($pdf->wrap($line, $right - $left - 8, 9.5) as $wrapped) {
                    $pdf->text($wrapped, $left + 4, $top, 9.5);
                    $top += 12.5;
                }
            }
            $top += 8;
        }
        if ($order->amount_cents > 0) {
            $pdf->text('Afgesproken prijs excl. btw', $left + 4, $top, 9.5);
            $pdf->text(PurchaseOrderLanguage::money($order->amount_cents, 'nl'), $right - 4, $top, 9.5, true, '#1d2733', 'right');
            $top += 20;
        }
        foreach ($order->notes !== '' ? $pdf->wrap($order->notes, $right - $left, 9.5) : [] as $noteLine) {
            if ($top + 12 > $document->bottom()) {
                $top = $document->newPage();
            }
            $pdf->text($noteLine, $left, $top, 9.5);
            $top += 12.5;
        }

        return $document->output(static fn (int $page, int $pages): string => "Pagina {$page} van {$pages}");
    }

    /**
     * The delivery address: the one on the order, otherwise our warehouse (the company address).
     *
     * @return list<string>
     */
    private function deliveryLines(TransportOrder $order): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $order->delivery_to) ?: []), static fn (string $line): bool => $line !== ''));
        if ($lines !== []) {
            return $lines;
        }
        $company = $this->profile->get();

        return array_values(array_filter([$company['name'], ...preg_split('/\R/', $company['address']) ?: []], static fn (string $line): bool => trim($line) !== ''));
    }

    private static function typeLabel(string $type): string
    {
        return match ($type) {
            'container_20ft' => '20ft container', 'container_40ft' => '40ft container', 'container_45ft' => '45ft container',
            'megatrailer' => 'Megatrailer', 'vrachtwagen' => 'Vrachtwagen', default => 'Anders',
        };
    }
}
