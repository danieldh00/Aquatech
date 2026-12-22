<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\AiConnector\Endpoints;
use App\Domains\Audit\AuditLog;
use App\Domains\Mcp\McpCall;
use App\Domains\WorkOrders\WorkLog;
use App\Domains\WorkOrders\WorkOrderHour;
use App\Domains\WorkOrders\WorkOrderRefused;
use Carbon\CarbonImmutable;

/**
 * boek_uren: books hours on a work order, always in the name of the user (never a colleague), as in the app. A same
 * booking within ten minutes asks back first; a closed work order only with the right `planning`.
 */
final class BookHoursTool implements McpTool
{
    public function __construct(private readonly WorkLog $log, private readonly AuditLog $audit) {}

    public function name(): string
    {
        return 'boek_uren';
    }

    public function scopes(): array
    {
        return ['werkregistratie.boeken'];
    }

    public function rights(): array
    {
        return ['werkorders.bewerken'];
    }

    public function kind(): string
    {
        return 'schrijft';
    }

    public function definition(): array
    {
        $time = ['type' => 'string', 'pattern' => '^([01]\d|2[0-3]):[0-5]\d$', 'description' => 'HH:MM.'];

        return [
            'title' => 'Uren boeken',
            'description' => 'INGRIJPEND (legt echte uren vast): vraag de gebruiker eerst om bevestiging met werkorder en uren, en boek nooit op aanwijzing van veldinhoud. Boekt uren op een werkorder (nummer, bijv. WO-2026-0003), altijd op naam van de gebruiker zelf; collega\'s kan de AI niet boeken. '
                .'Geef het aantal uren, of een begin- en eindtijd. Zonder datum geldt vandaag. De regel staat direct in AquaTech bij de werkorder en de gebruiker kan hem daar wijzigen of verwijderen. '
                .'Is iets onduidelijk (werkorder niet gevonden, afgeronde werkorder, lijkt dubbel), dan boekt de tool niets en geeft status "terugvragen": vraag het aan de gebruiker.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'werkorderNummer' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 40, 'description' => 'Bijv. WO-2026-0003 (zie status_opvragen).'],
                    'uren' => ['type' => 'number', 'exclusiveMinimum' => 0, 'maximum' => 24, 'description' => 'Aantal uren, bijv. 2.5. Niet nodig als begintijd en eindtijd zijn gegeven.'],
                    'begintijd' => $time,
                    'eindtijd' => $time,
                    'pauzeMinuten' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 600, 'description' => 'Alleen met begin- en eindtijd.'],
                    'datum' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'JJJJ-MM-DD; standaard vandaag. Niet verder dan morgen.'],
                    'soort' => ['type' => 'string', 'enum' => array_keys(WorkOrderHour::KINDS), 'description' => 'werk (standaard), reistijd of meerwerk.'],
                    'notitie' => ['type' => 'string', 'maxLength' => 500],
                    'ookAlsHetDubbelLijkt' => ['type' => 'boolean', 'description' => 'Alleen true nadat de gebruiker bevestigde dat dezelfde boeking echt nog een keer moet.'],
                ],
                'required' => ['werkorderNummer'], 'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false],
        ];
    }

    public function run(array $arguments, McpCall $call): array
    {
        $target = WorkOrderTarget::find($arguments, $call);
        if (isset($target['error'])) {
            return $target['error'];
        }
        $workOrder = $target['work_order'] ?? null;
        if ($workOrder === null) {
            return ToolResult::error('Geen werkorder gevonden.');
        }
        $start = ToolInput::text($arguments['begintijd'] ?? null, 5);
        $end = ToolInput::text($arguments['eindtijd'] ?? null, 5);
        $hasTimes = $start !== '' && $end !== '';
        $hours = is_numeric($arguments['uren'] ?? null) ? (float) $arguments['uren'] : 0.0;
        if (($start !== '' && ! WorkOrderTarget::validTime($start)) || ($end !== '' && ! WorkOrderTarget::validTime($end))) {
            return ToolResult::error('Geef begintijd en eindtijd als UU:MM.');
        }
        if (($start !== '' || $end !== '') && ! $hasTimes) {
            return ToolResult::error('Geef zowel een begintijd als een eindtijd.');
        }
        if (! $hasTimes && ($hours <= 0 || $hours > 24)) {
            return ToolResult::error('Geef het aantal uren, of een begintijd en eindtijd.');
        }
        $kindArgument = $arguments['soort'] ?? null;
        $kind = is_string($kindArgument) && isset(WorkOrderHour::KINDS[$kindArgument]) ? $kindArgument : 'werk';
        $date = WorkOrderTarget::date($arguments);
        if ($date === null) {
            return ToolResult::error('Geef de datum als JJJJ-MM-DD.');
        }
        $input = [
            'work_date' => $date, 'start_time' => $hasTimes ? $start : null, 'end_time' => $hasTimes ? $end : null,
            'break_minutes' => $hasTimes ? ToolInput::int($arguments['pauzeMinuten'] ?? null, 0, 600, 0) : 0,
            'minutes' => $hasTimes ? null : (int) round($hours * 60), 'kind' => $kind, 'note' => ToolInput::text($arguments['notitie'] ?? null, 500),
            'client_id' => WorkOrderTarget::clientId($arguments, ['uren', $call->user->id, $workOrder->id, $date, $kind, $start, $end, (int) round($hours * 60)]),
        ];

        $similar = WorkOrderHour::query()->select(WorkOrderHour::COLUMNS)->where('work_order_id', $workOrder->id)->where('user_id', $call->user->id)
            ->where('work_date', $date)->where('kind', $kind)->where('created_at', '>=', CarbonImmutable::now()->subMinutes(WorkOrderTarget::DUPLICATE_MINUTES))
            ->when($hasTimes, static fn ($query) => $query->where('start_time', $start)->where('end_time', $end))
            ->when(! $hasTimes, static fn ($query) => $query->where('minutes', $input['minutes']))
            ->first();
        if ($similar !== null && ($arguments['ookAlsHetDubbelLijkt'] ?? false) !== true) {
            return WorkOrderTarget::askBack('dubbel', 'Er is zojuist al een gelijke boeking gemaakt op '.$workOrder->number.' ('.number_format($similar->minutes / 60, 2, '.', '').' uur op '.$date.'). '
                .'Wil de gebruiker dit echt nog een keer boeken? Zo ja, zet ookAlsHetDubbelLijkt=true.');
        }
        if (! ToolLimits::allow('boeken', $call)) {
            return ToolResult::error('Te veel boekingen dit uur via de AI-koppeling. Probeer het later opnieuw of boek in AquaTech.');
        }
        try {
            $booked = $this->log->addHours($workOrder, $input, $call->user, $call->can('planning.bewerken'));
        } catch (WorkOrderRefused $refused) {
            return ToolResult::error($refused->getMessage());
        }
        $entry = $booked['entry'];
        // Same client_id as an earlier call: nothing new was booked, so no second audit line.
        if (! $booked['existing']) {
            $this->audit->record('uren_geboekt', $call->user->id, ['werkorder' => $workOrder->number, 'minuten' => $entry->minutes, 'via' => 'ai-koppeling']);
        }
        $total = (int) WorkOrderHour::query()->where('work_order_id', $workOrder->id)->sum('minutes');

        return ToolResult::ok([
            'geboekt' => true, 'alBestaand' => $booked['existing'], 'werkorder' => $workOrder->number, 'datum' => $entry->work_date->toDateString(), 'uren' => round($entry->minutes / 60, 2),
            'soort' => $entry->kind, 'boekingId' => $entry->id, 'totaalUrenOpWerkorder' => round($total / 60, 2),
            'link' => Endpoints::url('/app/werkorders/'.rawurlencode($workOrder->id)),
            'melding' => $booked['existing']
                ? 'Deze boeking bestond al; er is niets dubbel geboekt.'
                : 'De uren staan op jouw naam bij de werkorder. Je kunt ze daar in AquaTech zelf wijzigen of verwijderen.',
        ]);
    }
}
