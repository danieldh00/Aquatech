<?php

namespace App\Domains\Dashboard;

use App\Domains\Webshop\Report\SalesReport;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Calculates the value of one KPI: one query each, always filtered on the organisation (amounts in whole cents, ADR
 * 0016). The tables of other domains are read here only for these counts and sums, never written.
 */
final class KpiValues
{
    private const string ZONE = 'Europe/Amsterdam';

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * The first and last day (Amsterdam, inclusive) of a period, counted from `$today`.
     *
     * @return array{from: CarbonImmutable, to: CarbonImmutable}
     */
    public static function rangeOf(string $period, CarbonImmutable $today): array
    {
        $day = $today->setTimezone(self::ZONE)->startOfDay();

        return match ($period) {
            'week' => ['from' => $day->startOfWeek(), 'to' => $day->endOfWeek()->startOfDay()],
            '30dagen' => ['from' => $day->subDays(29), 'to' => $day],
            'jaar' => ['from' => $day->startOfYear(), 'to' => $day->endOfYear()->startOfDay()],
            default => ['from' => $day->startOfMonth(), 'to' => $day->endOfMonth()->startOfDay()],
        };
    }

    /**
     * The value, the unit (`cents` or `count`) and the explanation of a KPI.
     *
     * @return array{value: int, unit: string, detail: string}
     */
    public function compute(KpiDefinition $kpi, string $period, CarbonImmutable $today): array
    {
        $range = self::rangeOf($period, $today);
        $label = mb_strtolower(KpiCatalog::PERIODS[$period] ?? '');
        $from = $range['from']->toDateString();
        $to = $range['to']->toDateString();
        // Moments (timestamptz) of the period: from the start of the first day to the start of the day after the last.
        $fromAt = $range['from']->setTimezone(self::ZONE)->startOfDay();
        $toAt = $range['to']->setTimezone(self::ZONE)->addDay()->startOfDay();

        return match ($kpi->key) {
            'openstaand' => $this->openInvoices(),
            'vervallen' => $this->overdueInvoices($today->setTimezone(self::ZONE)->toDateString()),
            'omzet' => $this->invoiced($from, $to, $label),
            'offertes' => $this->openQuotes(),
            'offertes_akkoord' => $this->acceptedQuotes($fromAt, $toAt, $label),
            'werkorders_open' => $this->openWorkOrders(),
            'webshop_nieuw' => $this->newWebOrders(),
            'webshop_omzet' => $this->webRevenue($fromAt, $toAt, $label),
            'webshop_winst', 'webshop_marge' => $this->webProfit($kpi->key, $from, $to, $label),
            'voorraad_minimum' => $this->belowMinimum(),
            'inkooporders_open' => $this->openPurchaseOrders(),
            'bezetting' => $this->occupancy(self::rangeOf('week', $today)),
            default => ['value' => 0, 'unit' => 'count', 'detail' => ''],
        };
    }

    /** @return array{value: int, unit: string, detail: string} */
    private function openInvoices(): array
    {
        $row = DB::table('invoices')->where('tenant_id', $this->tenancy->id())->where('status', 'definitief')
            ->selectRaw('coalesce(sum(total_cents), 0) as amount, count(*) as count')->first();

        return ['value' => self::cents($row?->amount), 'unit' => 'cents', 'detail' => self::count($row?->count).' open '.self::plural($row?->count, 'factuur', 'facturen').' (incl. btw)'];
    }

    /** @return array{value: int, unit: string, detail: string} */
    private function overdueInvoices(string $today): array
    {
        $row = DB::table('invoices')->where('tenant_id', $this->tenancy->id())->where('status', 'definitief')->where('kind', 'factuur')->where('due_date', '<', $today)
            ->selectRaw('coalesce(sum(total_cents), 0) as amount, count(*) as count')->first();

        return ['value' => self::count($row?->count), 'unit' => 'count', 'detail' => self::euros($row?->amount).' voorbij de vervaldatum'];
    }

    /** @return array{value: int, unit: string, detail: string} */
    private function invoiced(string $from, string $to, string $label): array
    {
        $row = DB::table('invoices')->where('tenant_id', $this->tenancy->id())->whereIn('status', ['definitief', 'betaald'])->whereBetween('invoice_date', [$from, $to])
            ->selectRaw('coalesce(sum(excl_cents), 0) as amount, count(*) as count')->first();

        return ['value' => self::cents($row?->amount), 'unit' => 'cents', 'detail' => 'excl. btw, '.self::count($row?->count).' '.self::plural($row?->count, 'document', 'documenten').' ('.$label.')'];
    }

    /** @return array{value: int, unit: string, detail: string} */
    private function openQuotes(): array
    {
        $row = DB::table('quotes')->where('tenant_id', $this->tenancy->id())->where('status', 'verzonden')->whereNull('deleted_at')->whereNull('archived_at')
            ->selectRaw('count(*) as count, coalesce(sum(excl_cents), 0) as amount')->first();

        return ['value' => self::count($row?->count), 'unit' => 'count', 'detail' => self::euros($row?->amount).' excl. btw wacht op antwoord'];
    }

    /** @return array{value: int, unit: string, detail: string} */
    private function acceptedQuotes(CarbonImmutable $from, CarbonImmutable $to, string $label): array
    {
        $row = DB::table('quotes')->where('tenant_id', $this->tenancy->id())->where('status', 'akkoord')->whereNull('deleted_at')->whereNull('archived_at')
            ->where('responded_at', '>=', $from)->where('responded_at', '<', $to)
            ->selectRaw('count(*) as count, coalesce(sum(excl_cents), 0) as amount')->first();

        return ['value' => self::count($row?->count), 'unit' => 'count', 'detail' => self::euros($row?->amount).' excl. btw ('.$label.')'];
    }

    /** @return array{value: int, unit: string, detail: string} */
    private function openWorkOrders(): array
    {
        $row = DB::table('work_orders')->where('tenant_id', $this->tenancy->id())->whereNull('deleted_at')->whereNull('archived_at')->whereIn('status', ['open', 'gepland', 'bezig'])
            ->selectRaw("count(*) as count, count(*) filter (where status = 'open') as unplanned")->first();

        return ['value' => self::count($row?->count), 'unit' => 'count', 'detail' => self::count($row?->unplanned).' nog niet ingepland'];
    }

    /** @return array{value: int, unit: string, detail: string} */
    private function newWebOrders(): array
    {
        $row = DB::table('web_orders')->where('tenant_id', $this->tenancy->id())->where('status', 'nieuw')
            ->selectRaw('count(*) as count, coalesce(sum(total_incl_cents), 0) as amount')->first();

        return ['value' => self::count($row?->count), 'unit' => 'count', 'detail' => self::euros($row?->amount).' incl. btw'];
    }

    /** @return array{value: int, unit: string, detail: string} */
    private function webRevenue(CarbonImmutable $from, CarbonImmutable $to, string $label): array
    {
        $row = DB::table('web_orders')->where('tenant_id', $this->tenancy->id())->where('status', '<>', 'geannuleerd')
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->selectRaw('count(*) as count, coalesce(sum(total_incl_cents), 0) as amount')->first();

        return ['value' => self::cents($row?->amount), 'unit' => 'cents', 'detail' => 'incl. btw, '.self::count($row?->count).' '.self::plural($row?->count, 'bestelling', 'bestellingen').' ('.$label.')'];
    }

    /**
     * Gross profit (cents) or margin (basis points, `percent`) of the webshop, from the same report as Rapportage: an
     * unknown purchase price stays out of both and is reported in the detail, never guessed.
     *
     * @return array{value: int, unit: string, detail: string}
     */
    private function webProfit(string $key, string $from, string $to, string $label): array
    {
        $totals = (new SalesReport)->build($from, $to, 'month')['totals'];
        $unknown = $totals['unknown_qty'] > 0 ? ', '.rtrim(rtrim(number_format($totals['unknown_qty'], 3, ',', '.'), '0'), ',').' stuks zonder inkoopprijs' : '';
        if ($key === 'webshop_marge') {
            $margin = $totals['margin_pct'];

            return ['value' => $margin === null ? 0 : (int) round($margin * 100), 'unit' => 'percent', 'detail' => ($margin === null ? 'nog geen bekende inkoopprijs' : 'van de omzet met bekende inkoopprijs').$unknown.' ('.$label.')'];
        }

        return ['value' => $totals['profit_cents'], 'unit' => 'cents', 'detail' => 'excl. btw, zonder verzendkosten'.$unknown.' ('.$label.')'];
    }

    /** @return array{value: int, unit: string, detail: string} */
    private function belowMinimum(): array
    {
        $count = DB::table('stock_levels as level')->join('articles as article', 'article.id', '=', 'level.article_id')
            ->where('level.tenant_id', $this->tenancy->id())->where('article.tenant_id', $this->tenancy->id())
            ->whereNull('article.archived_at')->where('article.is_group', false)->where('article.stock_managed', true)
            ->where('level.min_qty', '>', 0)->whereColumn('level.on_hand', '<', 'level.min_qty')->count();

        return ['value' => $count, 'unit' => 'count', 'detail' => self::plural($count, 'artikel moet', 'artikelen moeten').' worden bijbesteld'];
    }

    /** @return array{value: int, unit: string, detail: string} */
    private function openPurchaseOrders(): array
    {
        $count = DB::table('purchase_orders')->where('tenant_id', $this->tenancy->id())->whereIn('status', ['besteld', 'deels_ontvangen'])->count();

        return ['value' => $count, 'unit' => 'count', 'detail' => self::plural($count, 'inkooporder wacht', 'inkooporders wachten').' op ontvangst'];
    }

    /**
     * @param  array{from: CarbonImmutable, to: CarbonImmutable}  $week
     * @return array{value: int, unit: string, detail: string}
     */
    private function occupancy(array $week): array
    {
        $row = DB::table('work_orders')->where('tenant_id', $this->tenancy->id())->whereNull('deleted_at')->whereNull('archived_at')
            ->whereIn('status', ['gepland', 'bezig', 'gereed'])->whereBetween('planned_date', [$week['from']->toDateString(), $week['to']->toDateString()])
            ->selectRaw('count(*) as count, count(distinct assignee_id) as staff')->first();
        $staff = self::count($row?->staff);

        return ['value' => self::count($row?->count), 'unit' => 'count', 'detail' => 'werkorders ingepland, '.$staff.' uitvoerder'.($staff === 1 ? '' : 's').' ('.$week['from']->format('d').'-'.$week['to']->format('d/m').')'];
    }

    private static function count(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function cents(mixed $value): int
    {
        return is_numeric($value) ? (int) round((float) $value) : 0;
    }

    /** An amount in cents as `€ 1.234,56`. */
    private static function euros(mixed $cents): string
    {
        return '€ '.number_format(self::cents($cents) / 100, 2, ',', '.');
    }

    private static function plural(mixed $count, string $one, string $many): string
    {
        return self::count($count) === 1 ? $one : $many;
    }
}
