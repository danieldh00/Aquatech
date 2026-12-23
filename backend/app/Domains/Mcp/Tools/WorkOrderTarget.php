<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpCall;
use App\Domains\Mcp\McpLookups;
use App\Domains\Settings\Modules;
use App\Domains\WorkOrders\WorkOrder;
use Carbon\CarbonImmutable;

/**
 * The work order a booking tool writes on, by number: it must exist in this organisation and, for whoever has no
 * right `planning`, not be closed (same rule as in the app). Also the duplicate window of the booking tools.
 */
final class WorkOrderTarget
{
    /** A same booking within this many minutes asks back first (as in the old application). */
    public const int DUPLICATE_MINUTES = 10;

    /**
     * The answer while the module Werkorders is off (the app refuses the same changes), or null.
     *
     * @return array<string, mixed>|null
     */
    public static function moduleOff(): ?array
    {
        return app(Modules::class)->isOn('werkorders') ? null : ToolResult::error('De module Werkorders staat uit in AquaTech. Zet hem aan in Beheer > Modules.');
    }

    /**
     * The work order, or the error result to return.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{work_order?: WorkOrder, error?: array<string, mixed>}
     */
    public static function find(array $arguments, McpCall $call): array
    {
        $off = self::moduleOff();
        if ($off !== null) {
            return ['error' => $off];
        }
        if (! ToolLimits::allow('lezen', $call)) {
            return ['error' => ToolResult::error(ToolLimits::READS_LIMITED)];
        }
        $number = ToolInput::text($arguments['werkorderNummer'] ?? null, 40);
        $workOrder = $number === '' ? null : WorkOrder::query()->select(WorkOrder::COLUMNS)
            ->whereIn('number', array_values(array_unique([$number, mb_strtoupper($number)])))->whereNull('deleted_at')->first();
        if ($workOrder === null) {
            return ['error' => ToolResult::error('Geen werkorder met dit nummer gevonden in deze omgeving. Controleer het nummer (bijv. WO-2026-0003).')];
        }
        if ($workOrder->isLocked() && ! $call->can('planning.bewerken')) {
            return ['error' => ToolResult::error("Werkorder {$workOrder->number} is afgerond; vraag de planner of beheerder om de registratie aan te passen.")];
        }

        return ['work_order' => $workOrder];
    }

    /**
     * The date of a booking: the given date (JJJJ-MM-DD) or today; null for a date that does not exist, so the tool
     * answers with a readable error before any query uses it (the input schema pattern is not enforced).
     *
     * @param  array<string, mixed>  $arguments
     */
    public static function date(array $arguments): ?string
    {
        $date = ToolInput::text($arguments['datum'] ?? null, 10);
        if ($date === '') {
            return McpLookups::today();
        }
        // A plain check instead of Carbon: createFromFormat throws on text like "morgen" instead of returning null.
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) !== 1) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $date : null;
    }

    /** Whether a time is a valid HH:MM. */
    public static function validTime(string $time): bool
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1;
    }

    /**
     * A key for the booking derived from what is booked, per window of ten minutes: a retry or a second call at the
     * same time hits the unique (tenant_id, client_id) index and returns the first booking instead of a second one.
     * Null when the user asked to book again on purpose.
     *
     * @param  array<string, mixed>  $arguments
     * @param  list<string|int>  $parts
     */
    public static function clientId(array $arguments, array $parts): ?string
    {
        if (($arguments['ookAlsHetDubbelLijkt'] ?? false) === true) {
            return null;
        }
        $window = intdiv(CarbonImmutable::now()->getTimestamp(), self::DUPLICATE_MINUTES * 60);

        // Keyed with the app key, so a colleague cannot compute someone else's key from visible booking details.
        return 'mcp-'.substr(hash_hmac('sha256', 'mcp-client-id|'.implode('|', [...$parts, $window]), config()->string('app.key')), 0, 40);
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
