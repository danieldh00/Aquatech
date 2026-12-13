<?php

namespace App\Domains\Webshop\Insights;

use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Own purchase funnel of the shop: per organisation, day (Amsterdam) and step how many times the step was reached. Only
 * counters, nothing about who it was. They are page views and actions, not unique visitors, so the percentages are
 * indicative. The shop reports the steps it sees itself (SHOP_STEPS) only after the visitor gave consent for it; the
 * API counts order, paid and signup itself.
 */
final class ShopFunnel
{
    public const string TIME_ZONE = 'Europe/Amsterdam';

    /** The steps in the order a customer goes through them. */
    public const array STEPS = [
        'product' => 'Productpagina bekeken',
        'cart_add' => 'In winkelwagen gelegd',
        'cart' => 'Winkelwagen bekeken',
        'checkout' => 'Afrekenen geopend',
        'order' => 'Bestelling geplaatst',
        'paid' => 'Online betaald',
    ];

    /** Counted next to the funnel. */
    public const array EXTRA = [
        'checkout_login' => 'Inlogmuur bij afrekenen getoond',
        'signup' => 'Account aangemaakt',
    ];

    /** What the shop reports itself; the other steps the API counts. */
    public const array SHOP_STEPS = ['product', 'cart_add', 'cart', 'checkout', 'checkout_login'];

    public const int MAX_AGE_DAYS = 400;

    public const int MAX_RANGE_DAYS = 366;

    /** Counts one time a step; an unknown step does nothing. */
    public function count(string $step): bool
    {
        if (! isset(self::STEPS[$step]) && ! isset(self::EXTRA[$step])) {
            return false;
        }
        DB::statement(
            'INSERT INTO shop_funnel_days (id, tenant_id, day, step, hits) VALUES (?, ?, ?, ?, 1) '
            .'ON CONFLICT (tenant_id, day, step) DO UPDATE SET hits = shop_funnel_days.hits + 1',
            [(string) Str::uuid7(), app(Tenancy::class)->id(), CarbonImmutable::now(self::TIME_ZONE)->format('Y-m-d'), $step],
        );

        return true;
    }

    /**
     * The overview of the last `$days` days (today included): per step the total and the share of the previous step,
     * and the numbers per day.
     *
     * @return array{days: int, from: string, to: string, steps: list<array{key: string, label: string, count: int, of_previous: float|null}>, extra: list<array{key: string, label: string, count: int}>, per_day: list<array<string, int|string>>}
     */
    public function report(int $days): array
    {
        $span = min(self::MAX_RANGE_DAYS, max(1, $days));
        $today = CarbonImmutable::now(self::TIME_ZONE)->startOfDay();
        $from = $today->subDays($span - 1)->format('Y-m-d');
        $to = $today->format('Y-m-d');

        /** @var array<string, int> $totals */
        $totals = [];
        /** @var array<string, array<string, int>> $byDay */
        $byDay = [];
        foreach (FunnelDay::query()->where('day', '>=', $from)->where('day', '<=', $to)->orderBy('day')->get() as $row) {
            $day = $row->day->format('Y-m-d');
            $totals[$row->step] = ($totals[$row->step] ?? 0) + $row->hits;
            $byDay[$day][$row->step] = $row->hits;
        }

        $previous = null;
        $steps = [];
        foreach (self::STEPS as $key => $label) {
            $count = $totals[$key] ?? 0;
            $steps[] = ['key' => $key, 'label' => $label, 'count' => $count, 'of_previous' => $previous === null ? null : ($previous > 0 ? round($count / $previous * 100, 1) : null)];
            $previous = $count;
        }
        $extra = [];
        foreach (self::EXTRA as $key => $label) {
            $extra[] = ['key' => $key, 'label' => $label, 'count' => $totals[$key] ?? 0];
        }
        ksort($byDay);
        $perDay = [];
        foreach ($byDay as $day => $counts) {
            $entry = ['day' => (string) $day];
            foreach ([...array_keys(self::STEPS), ...array_keys(self::EXTRA)] as $key) {
                $entry[$key] = $counts[$key] ?? 0;
            }
            $perDay[] = $entry;
        }

        return ['days' => $span, 'from' => $from, 'to' => $to, 'steps' => $steps, 'extra' => $extra, 'per_day' => $perDay];
    }

    /** Wipes the day counters older than 400 days, in every organisation. */
    public function prune(): int
    {
        $deleted = FunnelDay::query()->withoutGlobalScopes()->where('day', '<', CarbonImmutable::now(self::TIME_ZONE)->subDays(self::MAX_AGE_DAYS)->format('Y-m-d'))->delete();

        return is_int($deleted) ? $deleted : 0;
    }
}
