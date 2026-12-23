<?php

namespace App\Domains\WorkOrders;

/**
 * What an Installatie quote adds to a work order (ADR 0172): the posts with their situation and hours, the material and
 * costs behind them, the travel per day and who comes along on which day. The crew and the travel are for the planning, the
 * cost and the margin only: they never change what the customer pays.
 *
 * @phpstan-import-type Document from WorkOrderData
 * @phpstan-import-type QuoteForWorkOrder from WorkOrderBook
 *
 * @phpstan-type PlannedPerson array{id: string, name: string, hundredths: int, cost_rate_cents: int}
 * @phpstan-type PlannedJob array{lead_hundredths: int, travel_hundredths: int, km_hundredths: int, km_rate_cents: int, helpers: list<PlannedPerson>, companies: list<array{id: string, name: string, hired_cents: int}>}
 */
final class InstallationWork
{
    /**
     * The posts, costs, travel and crew of a quote for the document of its work order; material and steps are made by
     * WorkOrderBook. Empty for a quote without them.
     *
     * @param  QuoteForWorkOrder  $quote
     * @return array<string, mixed>
     */
    public static function fromQuote(array $quote): array
    {
        $posts = [];
        $costs = [];
        foreach ($quote['lines'] as $line) {
            $post = $line['post'] ?? null;
            if ($post === null) {
                continue;
            }
            $posts[] = [
                'id' => $post['id'], 'name' => $line['description'], 'kind' => $post['kind'], 'situation' => $post['situation'], 'situation_text' => $post['situation_text'],
                'note' => $line['note'] ?? '', 'normal_hours' => $post['normal_minutes'] / 6000, 'expected_hours' => $post['expected_minutes'] / 6000, 'reason' => $post['reason'],
                // A labour post has no material of its own: that stands in the lines of the quote.
                'no_material' => $line['section'] === 'arbeid',
            ];
            foreach ($post['costs'] as $cost) {
                $costs[] = ['id' => 'k'.(count($costs) + 1), 'post_id' => $post['id'], ...$cost];
            }
        }
        $job = $quote['job'] ?? null;
        $workshop = $quote['workshop_minutes'] ?? null;

        return ['posts' => $posts, 'other_costs' => $costs, 'travel' => $job['travel'] ?? null, 'workshop_hours' => $workshop === null ? null : $workshop / 6000, 'crew_days' => $job['crew'] ?? []];
    }

    /**
     * The hours, kilometres and people that were planned, or null for a job without travel and crew.
     *
     * @param  Document  $data
     * @return PlannedJob|null
     */
    public static function planned(array $data, int $days): ?array
    {
        $travel = $data['travel'];
        if ($travel === null) {
            return null;
        }
        $minutes = (int) round(array_sum(array_map(static fn (array $step): float => $step['hours'], $data['steps'])) * 6000);
        $helpers = [];
        $companies = [];
        // Without a crew of its own the installers in the price travel; with one the lead installer and who comes along.
        $leads = $data['crew_days'] === [] ? $travel['installers'] : 1;
        $people = array_fill(1, max(1, $days), $leads);
        foreach ($data['crew_days'] as $member) {
            if ($member['kind'] === 'bedrijf') {
                $minutes -= $member['hours_hundredths'] * 60;
                $companies[] = ['id' => $member['id'], 'name' => $member['name'], 'hired_cents' => $member['hired_cents'] ?? 0];

                continue;
            }
            $present = 0;
            foreach ($member['days'] as $day) {
                if (isset($people[$day])) {
                    $people[$day]++;
                    $present++;
                }
            }
            $minutes -= intdiv($present * $travel['day_minutes_hundredths'] * $member['tempo_pct'], 100);
            $helpers[] = [
                'id' => $member['id'], 'name' => $member['name'], 'cost_rate_cents' => $member['cost_rate_cents'] ?? 0,
                'hundredths' => intdiv($present * ($travel['day_minutes_hundredths'] + $travel['minutes_hundredths']), 60),
            ];
        }
        $vans = array_sum(array_map(static fn (int $count): int => intdiv($count + $travel['per_van'] - 1, $travel['per_van']), $people));

        return [
            'lead_hundredths' => intdiv(max(0, $minutes), 60), 'travel_hundredths' => intdiv(count($people) * $leads * $travel['minutes_hundredths'], 60),
            'km_hundredths' => $vans * $travel['km_hundredths'], 'km_rate_cents' => $travel['km_rate_cents'] ?? 0, 'helpers' => $helpers, 'companies' => $companies,
        ];
    }

    /**
     * How long one working day of the job is in hours, travel included: the planned hours without the time in the workshop,
     * shared by the installers of the quote and spread over the days, plus the travel of a day (Melding: TAK-0411, TAK-0417).
     * The planning draws the work order this long on each of its days.
     *
     * @param  Document  $data
     */
    public static function dayHours(array $data, int $days): float
    {
        $onsite = max(0.0, array_sum(array_column($data['steps'], 'hours')) - ($data['workshop_hours'] ?? 0));
        $travel = $data['travel'];
        // The days of a quote are calculated with its travel. Without them the days may not be filled in yet: at most 8 hours a day.
        $spread = $travel === null ? max($days, (int) ceil($onsite / 8)) : $days;

        $hours = $onsite / ($travel['installers'] ?? 1) / max(1, $spread);
        // Helpers and hired companies make the days fewer, not longer than the working day of the quote.
        if ($travel !== null && $data['crew_days'] !== []) {
            $hours = min($hours, $travel['day_minutes_hundredths'] / 6000);
        }

        // Without work on site nobody drives there.
        return $onsite <= 0.0 ? 0.0 : round($hours + ($travel['minutes_hundredths'] ?? 0) / 6000, 2);
    }

    /**
     * The posts with material that have none yet and were not ticked "geen materiaal": the work order cannot be Gereed.
     *
     * @param  Document  $data
     * @return list<string>
     */
    public static function withoutMaterial(array $data): array
    {
        $filled = [];
        foreach ($data['materials'] as $material) {
            if ($material['quantity_hundredths'] > 0) {
                $filled[$material['post_id']] = true;
            }
        }
        $names = [];
        foreach ($data['posts'] as $post) {
            if ($post['kind'] === 'materiaal_werk' && ! $post['no_material'] && ! isset($filled[$post['id']])) {
                $names[] = $post['name'] !== '' ? $post['name'] : 'zonder naam';
            }
        }

        return $names;
    }

    /**
     * The input of a screen with what it may not change put back: the posts and the travel come from the quote, only the
     * Beheerder ticks "geen materiaal" and Prefab and types the time in the workshop, and the crew is for whoever sees what it costs. A client that does not know posts
     * keeps the lines where they were: the post of a stored line never changes, because it decides what the customer sees.
     *
     * @param  Document  $stored
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function keep(array $stored, array $data, bool $beheer, bool $canCrew): array
    {
        $ticks = [];
        foreach ($beheer && is_array($data['posts'] ?? null) ? $data['posts'] : [] as $post) {
            if (is_array($post) && is_string($post['id'] ?? null)) {
                $ticks[$post['id']] = ($post['no_material'] ?? false) === true;
            }
        }
        $data['posts'] = array_map(static fn (array $post): array => [...$post, 'no_material' => $ticks[$post['id']] ?? $post['no_material']], $stored['posts']);
        unset($data['travel']);
        if (! $beheer) {
            unset($data['workshop_hours']);
        }
        if (! $canCrew) {
            unset($data['crew_days']);
        }
        $postIds = array_column($stored['posts'], 'id');
        foreach (['steps' => ['post_id'], 'materials' => ['post_id', 'note', 'prefab'], 'other_costs' => ['post_id']] as $list => $fields) {
            if (! is_array($data[$list] ?? null)) {
                continue;
            }
            $known = array_column($stored[$list], null, 'id');
            foreach ($data[$list] as $index => $line) {
                $old = is_array($line) && is_string($line['id'] ?? null) ? ($known[$line['id']] ?? null) : null;
                if (! is_array($line)) {
                    continue;
                }
                $post = $old['post_id'] ?? $line['post_id'] ?? '';
                $data[$list][$index] = [
                    ...array_intersect_key($old ?? [], array_flip($fields)), ...$line, 'post_id' => in_array($post, $postIds, true) ? $post : '',
                    ...($beheer || $list !== 'materials' ? [] : ['prefab' => $old['prefab'] ?? false]),
                ];
            }
        }

        return $data;
    }
}
