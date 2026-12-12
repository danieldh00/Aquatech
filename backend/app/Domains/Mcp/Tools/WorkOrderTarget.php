<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpCall;
use App\Domains\Mcp\McpLookups;
use App\Domains\WorkOrders\WorkOrder;

/**
 * The work order a booking tool writes on, by number: it must exist in this organisation and, for whoever has no
 * right `planning`, not be closed (same rule as in the app). Also the duplicate window of the booking tools.
 */
final class WorkOrderTarget
{
    /** A same booking within this many minutes asks back first (as in the old application). */
    public const int DUPLICATE_MINUTES = 10;

    /**
     * The work order, or the error result to return.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{work_order?: WorkOrder, error?: array<string, mixed>}
     */
    public static function find(array $arguments, McpCall $call): array
    {
        if (! ToolLimits::allow('lezen', $call)) {
            return ['error' => ToolResult::error(ToolLimits::READS_LIMITED)];
        }
        $number = ToolInput::text($arguments['werkorderNummer'] ?? null, 40);
        $workOrder = $number === '' ? null : WorkOrder::query()->select(WorkOrder::COLUMNS)
            ->whereIn('number', array_values(array_unique([$number, mb_strtoupper($number)])))->whereNull('deleted_at')->first();
        if ($workOrder === null) {
            return ['error' => ToolResult::error('Geen werkorder met dit nummer gevonden in deze omgeving. Controleer het nummer (bijv. WO-2026-0003).')];
        }
        if ($workOrder->isLocked() && ! $call->can('planning')) {
            return ['error' => ToolResult::error("Werkorder {$workOrder->number} is afgerond; vraag de planner of beheerder om de registratie aan te passen.")];
        }

        return ['work_order' => $workOrder];
    }

    /**
     * The date of a booking: the given date (JJJJ-MM-DD) or today.
     *
     * @param  array<string, mixed>  $arguments
     */
    public static function date(array $arguments): string
    {
        $date = ToolInput::text($arguments['datum'] ?? null, 10);

        return $date !== '' ? $date : McpLookups::today();
    }

    /**
     * The answer "nothing booked, ask the user" with one question.
     *
     * @return array<string, mixed>
     */
    public static function askBack(string $subject, string $question): array
    {
        return ToolResult::ok(['status' => 'terugvragen', 'geboekt' => false, 'vragen' => [['onderwerp' => $subject, 'vraag' => $question]], 'melding' => 'Er is niets geboekt.']);
    }
}
