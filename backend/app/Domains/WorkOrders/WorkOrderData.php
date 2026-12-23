<?php

namespace App\Domains\WorkOrders;

use App\Domains\Invoices\InvoiceMath;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The plan of the work in a work order (`data`): steps with hours, planned material, the zones and nozzle settings from
 * the planner and the delivery report. Cleans any input to that shape (same limits as the old app), and computes the
 * progress and the one-line summary for lists and the planning.
 *
 * @phpstan-type Step array{id: string, phase: string, title: string, details: string, hours: float, actual_hours: float|null, done: bool, post_id: string}
 * @phpstan-type PlannedMaterial array{id: string, article_id: string|null, code: string, description: string, quantity_hundredths: int, unit: string, unit_price_cents: int|null, vat_rate: int|null, from_order: bool, picked: bool, post_id: string, note: string, prefab: bool}
 * @phpstan-type OtherCost array{id: string, description: string, quantity_hundredths: int, unit_price_cents: int, vat_rate: int, post_id: string}
 * @phpstan-type Post array{id: string, name: string, kind: 'materiaal_werk'|'werk', situation: string, situation_text: string, note: string, normal_hours: float, expected_hours: float, reason: string, no_material: bool}
 * @phpstan-type Travel array{km_hundredths: int, minutes_hundredths: int, day_minutes_hundredths: int, per_van: int, km_rate_cents: int|null, installers: int}
 * @phpstan-type CrewMember array{id: string, kind: 'hulp'|'bedrijf', name: string, days: list<int>, tempo_pct: int, cost_rate_cents: int|null, hours_hundredths: int, hired_cents: int|null}
 * @phpstan-type Zone array{name: string, kind: string, parts: string, flow_lph: int, pipe_m: float, pressure_bar: float, required_bar: float, ok: bool}
 * @phpstan-type Head array{nr: int, zone: string, kind: string, nozzle: string, body: string, sector: string, arc: int, r: float, left: int, left_text: string, x: float, y: float}
 * @phpstan-type Design array{lawn_m2: float, sprinklers: int, zones: int, pressure_bar: float, flow_m3h: float, main_pipe: string, level: string}
 * @phpstan-type Report array{notes: string, completed_on: string, signed_by: string}
 * @phpstan-type Document array{design: Design|null, zones: list<Zone>, heads: list<Head>, steps: list<Step>, materials: list<PlannedMaterial>, other_costs: list<OtherCost>, posts: list<Post>, travel: Travel|null, workshop_hours: float|null, crew_days: list<CrewMember>, report: Report}
 */
final class WorkOrderData
{
    public const array PHASES = ['voorbereiding' => 'Voorbereiding', 'uitvoering' => 'Uitvoering', 'oplevering' => 'Oplevering'];

    public const int MAX_ITEMS = 400;

    public const int MAX_OTHER_COSTS = 100;

    /** The highest price of one line, in cents. */
    public const int MAX_PRICE_CENTS = 100_000_000;

    /**
     * Cleans a document.
     *
     * @param  array<array-key, mixed>  $data
     * @return Document
     */
    public static function clean(array $data): array
    {
        $design = is_array($data['design'] ?? null) ? $data['design'] : null;
        $report = is_array($data['report'] ?? null) ? $data['report'] : [];

        return [
            'design' => $design === null ? null : [
                'lawn_m2' => self::decimal($design['lawn_m2'] ?? 0, 0, 1e7),
                'sprinklers' => (int) self::decimal($design['sprinklers'] ?? 0, 0, 1e5),
                'zones' => (int) self::decimal($design['zones'] ?? 0, 0, 1e4),
                'pressure_bar' => self::decimal($design['pressure_bar'] ?? 0, 0, 100),
                'flow_m3h' => self::decimal($design['flow_m3h'] ?? 0, 0, 1000),
                'main_pipe' => self::text($design['main_pipe'] ?? '', 40),
                'level' => self::text($design['level'] ?? '', 40),
            ],
            'zones' => array_slice(array_map(self::zone(...), self::list($data['zones'] ?? null)), 0, 100),
            'heads' => array_slice(array_map(self::head(...), self::list($data['heads'] ?? null, 1000)), 0, 1000),
            'steps' => array_map(self::step(...), self::list($data['steps'] ?? null)),
            'materials' => array_map(self::material(...), self::list($data['materials'] ?? null)),
            'other_costs' => array_map(self::otherCost(...), self::list($data['other_costs'] ?? null, self::MAX_OTHER_COSTS)),
            'posts' => array_map(self::post(...), self::list($data['posts'] ?? null, 200)),
            'travel' => is_array($data['travel'] ?? null) ? self::travel($data['travel']) : null,
            // The part of the hours that is spent in the workshop; null = not filled in (Melding: TAK-0417).
            'workshop_hours' => is_numeric($data['workshop_hours'] ?? null) ? self::decimal($data['workshop_hours'], 0, 10000) : null,
            'crew_days' => array_map(self::crewMember(...), self::list($data['crew_days'] ?? null, 40)),
            'report' => [
                'notes' => self::text($report['notes'] ?? '', 4000),
                'completed_on' => self::date($report['completed_on'] ?? null) ?? '',
                'signed_by' => self::text($report['signed_by'] ?? '', 200),
            ],
        ];
    }

    /**
     * @param  array<array-key, mixed>  $step
     * @return Step
     */
    public static function step(array $step): array
    {
        $phase = is_string($step['phase'] ?? null) && isset(self::PHASES[$step['phase']]) ? $step['phase'] : 'uitvoering';
        $actual = $step['actual_hours'] ?? null;

        return [
            'id' => self::text($step['id'] ?? '', 40) ?: Str::lower(Str::random(8)),
            'phase' => $phase,
            'title' => self::text($step['title'] ?? '', 300),
            'details' => self::text($step['details'] ?? '', 2000),
            'hours' => self::decimal($step['hours'] ?? 0, 0, 10000),
            'actual_hours' => $actual === null || $actual === '' ? null : self::decimal($actual, 0, 10000),
            'done' => ($step['done'] ?? false) === true,
            'post_id' => self::text($step['post_id'] ?? '', 40),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $material
     * @return PlannedMaterial
     */
    public static function material(array $material): array
    {
        $articleId = $material['article_id'] ?? null;
        $quantity = $material['quantity_hundredths'] ?? 0;

        return [
            'id' => self::text($material['id'] ?? '', 40) ?: Str::lower(Str::random(8)),
            'article_id' => is_string($articleId) && Str::isUuid($articleId) ? $articleId : null,
            'code' => trim(self::text($material['code'] ?? '', 40)),
            'description' => self::text($material['description'] ?? '', 500),
            'quantity_hundredths' => is_int($quantity) ? max(-100_000_000, min(100_000_000, $quantity)) : 0,
            'unit' => trim(self::text($material['unit'] ?? '', 12)),
            // An own price (excl. VAT) for a line; null = the sale price of the article.
            'unit_price_cents' => is_int($material['unit_price_cents'] ?? null) ? self::price($material['unit_price_cents']) : null,
            'vat_rate' => is_int($material['vat_rate'] ?? null) ? self::vatRate($material['vat_rate']) : null,
            // Taken over from the sales order: that order's own lines are invoiced, never this line as well (ADR 0170).
            'from_order' => ($material['from_order'] ?? false) === true,
            'picked' => ($material['picked'] ?? false) === true,
            // The installation post it belongs to, empty for none (ADR 0172).
            'post_id' => self::text($material['post_id'] ?? '', 40),
            'note' => trim(self::text($material['note'] ?? '', 300)),
            // Prepared in the workshop; for the employees only.
            'prefab' => ($material['prefab'] ?? false) === true,
        ];
    }

    /**
     * A line of other costs (parking, hired equipment): a price excl. VAT, never stock.
     *
     * @param  array<array-key, mixed>  $cost
     * @return OtherCost
     */
    public static function otherCost(array $cost): array
    {
        $quantity = $cost['quantity_hundredths'] ?? 100;

        return [
            'id' => self::text($cost['id'] ?? '', 40) ?: Str::lower(Str::random(8)),
            'description' => trim(self::text($cost['description'] ?? '', 300)),
            'quantity_hundredths' => is_int($quantity) ? max(0, min(10_000_000, $quantity)) : 100,
            'unit_price_cents' => is_int($cost['unit_price_cents'] ?? null) ? self::price($cost['unit_price_cents']) : 0,
            'vat_rate' => is_int($cost['vat_rate'] ?? null) ? self::vatRate($cost['vat_rate']) : 21,
            'post_id' => self::text($cost['post_id'] ?? '', 40),
        ];
    }

    /**
     * An installation post of the quote: what the installer needs to know about it. Never shown to the customer.
     *
     * @param  array<array-key, mixed>  $post
     * @return Post
     */
    private static function post(array $post): array
    {
        return [
            'id' => self::text($post['id'] ?? '', 40),
            'name' => trim(self::text($post['name'] ?? '', 500)),
            'kind' => ($post['kind'] ?? null) === 'werk' ? 'werk' : 'materiaal_werk',
            'situation' => self::text($post['situation'] ?? '', 40),
            'situation_text' => self::text($post['situation_text'] ?? '', 300),
            'note' => self::text($post['note'] ?? '', 2000),
            'normal_hours' => self::decimal($post['normal_hours'] ?? 0, 0, 10000),
            'expected_hours' => self::decimal($post['expected_hours'] ?? 0, 0, 10000),
            'reason' => self::text($post['reason'] ?? '', 300),
            'no_material' => ($post['no_material'] ?? false) === true,
        ];
    }

    /**
     * Distance and time there and back, and the working day the quote was planned with.
     *
     * @param  array<array-key, mixed>  $travel
     * @return Travel
     */
    private static function travel(array $travel): array
    {
        return [
            'km_hundredths' => self::whole($travel['km_hundredths'] ?? null, 0, 1_000_000) ?? 0,
            'minutes_hundredths' => self::whole($travel['minutes_hundredths'] ?? null, 0, 288_000) ?? 0,
            'day_minutes_hundredths' => self::whole($travel['day_minutes_hundredths'] ?? null, 0, 144_000) ?? 48_000,
            'per_van' => self::whole($travel['per_van'] ?? null, 1, 9) ?? 2,
            'km_rate_cents' => self::whole($travel['km_rate_cents'] ?? null, 0, 100_000),
            // The installers in the price of the quote: they share the hours on site.
            'installers' => self::whole($travel['installers'] ?? null, 1, 20) ?? 1,
        ];
    }

    /**
     * A helper with the days he comes along, or a hired company with the hours it takes over.
     *
     * @param  array<array-key, mixed>  $member
     * @return CrewMember
     */
    private static function crewMember(array $member): array
    {
        $days = [];
        foreach (is_array($member['days'] ?? null) ? $member['days'] : [] as $day) {
            if (is_int($day) && $day >= 1 && $day <= 20) {
                $days[$day] = $day;
            }
        }
        sort($days);

        return [
            'id' => self::text($member['id'] ?? '', 40) ?: Str::lower(Str::random(8)),
            'kind' => ($member['kind'] ?? null) === 'bedrijf' ? 'bedrijf' : 'hulp',
            'name' => trim(self::text($member['name'] ?? '', 80)),
            'days' => $days,
            'tempo_pct' => self::whole($member['tempo_pct'] ?? null, 0, 100) ?? 0,
            'cost_rate_cents' => self::whole($member['cost_rate_cents'] ?? null, 0, 10_000_000),
            'hours_hundredths' => self::whole($member['hours_hundredths'] ?? null, 0, 1_000_000) ?? 0,
            'hired_cents' => self::whole($member['hired_cents'] ?? null, 0, 1_000_000_000),
        ];
    }

    private static function whole(mixed $value, int $min, int $max): ?int
    {
        return is_int($value) ? max($min, min($max, $value)) : null;
    }

    /**
     * Input of someone who does not see prices: without the prices and the other costs.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function withoutPrices(array $data): array
    {
        unset($data['other_costs']);
        if (is_array($data['materials'] ?? null)) {
            $data['materials'] = array_map(static fn (mixed $line): mixed => is_array($line) ? array_diff_key($line, ['unit_price_cents' => true, 'vat_rate' => true]) : $line, $data['materials']);
        }

        return $data;
    }

    /**
     * Whether a customer may see this planned material: what stands behind an installation post is internal (ADR 0172).
     *
     * @param  array<array-key, mixed>  $material
     */
    public static function customerSees(array $material): bool
    {
        return ($material['post_id'] ?? '') === '';
    }

    /** A price in cents within the limits. */
    public static function price(int $cents): int
    {
        return max(0, min(self::MAX_PRICE_CENTS, $cents));
    }

    /** A known VAT rate, else the standard one. */
    public static function vatRate(int $rate): int
    {
        return in_array($rate, InvoiceMath::VAT_RATES, true) ? $rate : 21;
    }

    /**
     * Progress: ticked steps, planned and actual hours, collected material.
     *
     * @param  array<array-key, mixed>  $data
     * @return array{steps: int, done: int, pct: int, hours: float, actual_hours: float, materials: int, picked: int}
     */
    public static function progress(array $data): array
    {
        $steps = self::list($data['steps'] ?? null);
        $materials = self::list($data['materials'] ?? null);
        $done = count(array_filter($steps, static fn (array $step): bool => ($step['done'] ?? false) === true));
        $hours = 0.0;
        $actual = 0.0;
        foreach ($steps as $step) {
            $hours += is_numeric($step['hours'] ?? null) ? (float) $step['hours'] : 0.0;
            $actual += is_numeric($step['actual_hours'] ?? null) ? (float) $step['actual_hours'] : 0.0;
        }

        return [
            'steps' => count($steps), 'done' => $done, 'pct' => $steps === [] ? 0 : (int) round($done / count($steps) * 100),
            'hours' => round($hours, 2), 'actual_hours' => round($actual, 2),
            'materials' => count($materials), 'picked' => count(array_filter($materials, static fn (array $material): bool => ($material['picked'] ?? false) === true)),
        ];
    }

    /**
     * Short description of the work for the planning: the first line of the instructions, else the size (zones,
     * sprinklers, lawn) plus the execution steps.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function summary(string $instructions, array $data, int $max = 160): string
    {
        $shorten = static fn (string $text): string => mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)).'…' : $text;
        foreach (preg_split('/\n+/', $instructions) ?: [] as $line) {
            if (trim($line) !== '') {
                return $shorten(trim($line));
            }
        }
        $design = is_array($data['design'] ?? null) ? $data['design'] : null;
        $facts = [];
        if ($design !== null) {
            $zones = is_numeric($design['zones'] ?? null) ? (int) $design['zones'] : 0;
            $sprinklers = is_numeric($design['sprinklers'] ?? null) ? (int) $design['sprinklers'] : 0;
            $lawn = is_numeric($design['lawn_m2'] ?? null) ? (int) round((float) $design['lawn_m2']) : 0;
            if ($zones > 0) {
                $facts[] = $zones.' zone'.($zones === 1 ? '' : 's');
            }
            if ($sprinklers > 0) {
                $facts[] = $sprinklers.' sproeier'.($sprinklers === 1 ? '' : 's');
            }
            if ($lawn > 0) {
                $facts[] = $lawn.' m² gazon';
            }
        }
        $work = [];
        foreach (self::list($data['steps'] ?? null) as $step) {
            $title = is_string($step['title'] ?? null) ? $step['title'] : '';
            if (($step['phase'] ?? '') === 'uitvoering' && $title !== '') {
                $work[$title] = true;
            }
        }

        return $shorten(implode(': ', array_filter([implode(', ', $facts), implode(', ', array_keys($work))], static fn (string $part): bool => $part !== '')));
    }

    /**
     * The work days of a job: from the planned date `days` work days (Monday to Friday; a start in the weekend counts).
     *
     * @return list<string>
     */
    public static function workDays(string $date, int $days): array
    {
        $current = CarbonImmutable::parse($date);
        $out = [$current->toDateString()];
        while (count($out) < max(1, min(20, $days))) {
            $current = $current->addDay();
            if (! $current->isWeekend()) {
                $out[] = $current->toDateString();
            }
        }

        return $out;
    }

    public static function text(mixed $value, int $max): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? mb_substr((string) $value, 0, $max) : '';
    }

    public static function date(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        [$year, $month, $day] = array_map(intval(...), explode('-', $value));

        return checkdate($month, $day, $year) ? $value : null;
    }

    public static function time(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1 ? $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $zone
     * @return Zone
     */
    private static function zone(array $zone): array
    {
        return [
            'name' => self::text($zone['name'] ?? '', 60), 'kind' => self::text($zone['kind'] ?? '', 60), 'parts' => self::text($zone['parts'] ?? '', 400),
            'flow_lph' => (int) round(self::decimal($zone['flow_lph'] ?? 0, 0, 1e6)), 'pipe_m' => self::decimal($zone['pipe_m'] ?? 0, 0, 1e5),
            'pressure_bar' => self::decimal($zone['pressure_bar'] ?? 0, -100, 100), 'required_bar' => self::decimal($zone['required_bar'] ?? 0, 0, 100),
            'ok' => ($zone['ok'] ?? true) !== false,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $head
     * @return Head
     */
    private static function head(array $head): array
    {
        return [
            'nr' => (int) self::decimal($head['nr'] ?? 0, 0, 1e5), 'zone' => self::text($head['zone'] ?? '', 60), 'kind' => self::text($head['kind'] ?? '', 60),
            'nozzle' => self::text($head['nozzle'] ?? '', 60), 'body' => self::text($head['body'] ?? '', 120), 'sector' => self::text($head['sector'] ?? '', 20),
            'arc' => (int) round(self::decimal($head['arc'] ?? 0, 0, 360)), 'r' => self::decimal($head['r'] ?? 0, 0, 100),
            'left' => (int) round(self::decimal($head['left'] ?? 0, 0, 360)), 'left_text' => self::text($head['left_text'] ?? '', 40),
            'x' => self::decimal($head['x'] ?? 0, -1e5, 1e5), 'y' => self::decimal($head['y'] ?? 0, -1e5, 1e5),
        ];
    }

    private static function decimal(mixed $value, float $min, float $max): float
    {
        $number = is_numeric($value) ? (float) $value : 0.0;

        return round(max($min, min($max, $number)), 2);
    }

    /**
     * The arrays in a list, at most $max.
     *
     * @return list<array<array-key, mixed>>
     */
    private static function list(mixed $value, int $max = self::MAX_ITEMS): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_slice(array_values(array_filter($value, is_array(...))), 0, $max);
    }
}
