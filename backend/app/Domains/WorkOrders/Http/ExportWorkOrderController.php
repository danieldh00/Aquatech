<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Team\SensitiveData;
use App\Domains\WorkOrders\WorkLog;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderData;
use App\Domains\WorkOrders\WorkOrderHour;
use App\Domains\WorkOrders\WorkOrderMaterial;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /api/workorders/{workOrder}.xlsx: one work order as Excel: the data, the steps per phase, the zones, the nozzle settings per head, the planned
 * material and the booked hours and material.
 */
final class ExportWorkOrderController
{
    public function __invoke(Request $request, WorkOrder $workOrder, WorkLog $log, XlsxWriter $writer): Response
    {
        $data = WorkOrderData::clean($workOrder->data);
        $customer = $workOrder->customer;
        $info = [
            ['Nummer', $workOrder->number],
            ['Omschrijving', $workOrder->title],
            ['Offerte', $workOrder->quote_number ?? ''],
            ['Status', WorkOrder::STATUSES[$workOrder->status] ?? $workOrder->status],
            ['Datum', $workOrder->planned_date?->format('d-m-Y') ?? ''],
            ['Starttijd', $workOrder->start_time ?? ''],
            ['Ploeg', $workOrder->crew],
            ['Klant', $workOrder->customer_name],
            ['Contactpersoon', $customer['contact'] ?? ''],
            ['Adres', str_replace("\n", ', ', $workOrder->address)],
            ['Telefoon', $customer['phone'] ?? ''],
            ['E-mail', $customer['email'] ?? ''],
            ['Werkinstructies', $workOrder->instructions],
            ['Bijzonderheden', $workOrder->site_notes],
        ];
        $steps = [];
        foreach (WorkOrderData::PHASES as $phase => $label) {
            foreach ($data['steps'] as $step) {
                if ($step['phase'] === $phase) {
                    $steps[] = [$label, $step['details'] === '' ? $step['title'] : $step['title'].' – '.$step['details'], $step['hours'], $step['actual_hours'] ?? '', $step['done'] ? 'ja' : 'nee'];
                }
            }
        }
        $zones = array_map(static fn (array $zone): array => [$zone['name'], $zone['kind'], $zone['parts'], $zone['flow_lph'] / 1000, $zone['pipe_m'], $zone['pressure_bar']], $data['zones']);
        $heads = array_map(static fn (array $head): array => [
            $head['nr'], $head['zone'], $head['nozzle'] !== '' ? $head['nozzle'] : $head['kind'], $head['body'], $head['sector'],
            $head['arc'] > 0 ? $head['arc'] : '', $head['r'], $head['left_text'], $head['x'], $head['y'],
        ], $data['heads']);
        // The posts of an Installatie quote (ADR 0172), without any amount.
        $names = array_column($data['posts'], 'name', 'id');
        $posts = array_map(static fn (array $post): array => [
            $post['name'], $post['kind'] === 'werk' ? 'Alleen werk' : 'Materiaal en werk', trim($post['situation'].' '.$post['situation_text']), $post['normal_hours'], $post['expected_hours'], $post['reason'], $post['note'],
        ], $data['posts']);
        $planned = array_map(static fn (array $material): array => [$material['code'], $material['description'], $material['quantity_hundredths'] / 100, $material['unit'], $material['picked'] ? 'ja' : 'nee', $names[$material['post_id']] ?? '', $material['note']], $data['materials']);
        $booked = $log->forWorkOrder($workOrder->id);
        $hours = array_map(static fn (WorkOrderHour $hour): array => [
            $hour->work_date->format('d-m-Y'), $hour->user_name, $hour->start_time ?? '', $hour->end_time ?? '', $hour->break_minutes, $hour->minutes / 60, $hour->note,
        ], $booked['hours']);
        $used = array_map(static fn (WorkOrderMaterial $material): array => [
            $material->used_on->format('d-m-Y'), $material->user_name, $material->code, $material->description, $material->quantity_hundredths / 100, $material->unit,
        ], $booked['materials']);

        $sheets = [
            ['name' => 'Werkorder', 'header' => ['Veld', 'Waarde'], 'rows' => $info],
            ['name' => 'Werkstappen', 'header' => ['Fase', 'Werkstap', 'Gepland (u)', 'Werkelijk (u)', 'Klaar'], 'rows' => $steps],
            ['name' => 'Zones', 'header' => ['Zone', 'Soort', 'Onderdelen', 'Debiet (m³/u)', 'Leiding (m)', 'Druk laatste kop (bar)'], 'rows' => $zones],
            ['name' => 'Afstelling koppen', 'header' => ['Nr', 'Zone', 'Kop', 'Behuizing', 'Sector', 'Sproeihoek (°)', 'Worp (m)', 'Linkerrand', 'X (m)', 'Y (m)'], 'rows' => $heads],
            ['name' => 'Materialen', 'header' => ['Artikelcode', 'Omschrijving', 'Aantal', 'Eenheid', 'Verzameld', 'Post', 'Notitie'], 'rows' => $planned],
            ...($posts === [] ? [] : [['name' => 'Installatieposten', 'header' => ['Post', 'Soort', 'Situatie', 'Normale uren', 'Verwachte uren', 'Reden', 'Interne notitie'], 'rows' => $posts]]),
            ['name' => 'Uren', 'header' => ['Datum', 'Medewerker', 'Begin', 'Eind', 'Pauze (min)', 'Uren', 'Opmerking'], 'rows' => $hours],
            ['name' => 'Materiaalverbruik', 'header' => ['Datum', 'Medewerker', 'Artikelcode', 'Omschrijving', 'Aantal', 'Eenheid'], 'rows' => $used],
        ];

        return new Response($writer->build(SensitiveData::sheets($sheets, [SensitiveData::CONTACT => ['Telefoon', 'E-mail']], $request->user())), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="werkorder-'.(string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $workOrder->number).'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
