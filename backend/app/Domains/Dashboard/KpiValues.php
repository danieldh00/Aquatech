<?php

namespace App\Domains\Dashboard;

use App\Domains\Invoices\OpenAmount;
use App\Domains\Quotes\DocumentKind;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Report\SalesReport;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderCosting;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Calculates the value of one KPI: one query each, always filtered on the organisation (amounts in whole cents, ADR
 * 0016). The tables of other domains are read here only for these counts and sums, never written.
 *
 * @phpstan-type KindFigure array{profit: int, revenue: int}
 * @phpstan-type KindFigures array{kinds: array{handel: KindFigure, installatie: KindFigure}, unknown: list<string>}
 */
final class KpiValues
{
    private const string ZONE = 'Europe/Amsterdam';

    /** Most work orders costed for one profit figure (each costing reads a few rows). */
    private const int PROFIT_WORK_ORDERS = 100;

    /** @var array<string, KindFigures> */
    private array $profitCache = [];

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
     * The value, the unit (`cents` or `count`) and the explanation of a KPI. Without `$amounts` a KPI that counts leaves
     * the amount out of its explanation.
     *
     * @return array{value: int, unit: string, detail: string}
     */
    public function compute(KpiDefinition $kpi, string $period, CarbonImmutable $today, bool $amounts): array
    {
        $range = self::rangeOf($period, $today);
        $label = mb_strtolower(KpiCatalog::PERIODS[$period] ?? '');
        $from = $range['from']->toDateString();
        $to = $range['to']->toDateString();
        // Moments (timestamptz) of the period: from the start of the first day to the start of the day after the last.
        // As UTC: a bound in Amsterdam time would be bound as its local clock string and read as UTC (1 or 2 hours off).
        $fromAt = $range['from']->setTimezone(self::ZONE)->startOfDay()->utc();
        $toAt = $range['to']->setTimezone(self::ZONE)->addDay()->startOfDay()->utc();

        return match ($kpi->key) {
            'openstaand' => $this->openInvoices(),
            'vervallen' => $this->overdueInvoices($today->setTimezone(self::ZONE)->toDateString()),
            'omzet' => $this->invoiced($from, $to, $label),
            'offertes' => $this->openQuotes($amounts),
            'offertes_akkoord' => $this->acceptedQuotes($fromAt, $toAt, $label, $amounts),
            'werkorders_open' => $this->openWorkOrders(),
            'webshop_nieuw' => $this->newWebOrders($amounts),
            'webshop_omzet' => $this->webRevenue($fromAt, $toAt, $label),
            'winst', 'marge' => $this->profit($kpi->key, $from, $to, $label),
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
            ->selectRaw('coalesce(sum('.OpenAmount::SQL.'), 0) as amount, count(*) filter (where '.OpenAmount::SQL.' <> 0) as count')->first();

        return ['value' => self::cents($row?->amount), 'unit' => 'cents', 'detail' => self::count($row?->count).' open '.self::plural($row?->count, 'factuur', 'facturen').' (incl. btw)'];
    }

    /** @return array{value: int, unit: string, detail: string} */
    private function overdueInvoices(string $today): array
    {
        $row = DB::table('invoices')->where('tenant_id', $this->tenancy->id())->where('status', 'definitief')->where('due_date', '<', $today)
            ->selectRaw('coalesce(sum('.OpenAmount::SQL.'), 0) as amount, count(*) filter (where '.OpenAmount::SQL.' <> 0) as count')->first();

        return ['value' => self::count($row?->count), 'unit' => 'count', 'detail' => self::euros($row?->amount).' voorbij de vervaldatum'];
    }

    /** @return array{value: int, unit: string, detail: string} */
    private function invoiced(string $from, string $to, string $label): array
    {
        $row = DB::table('invoices')->where('tenant_id', $this->tenancy->id())->whereIn('status', ['definitief', 'betaald'])->whereBetween('invoice_date', [$from, $to])
            ->selectRaw('coalesce(sum(excl_cents), 0) as amount, count(*) as count, coalesce(sum(excl_cents) filter (where '.DocumentKind::sql('invoices')." = 'installatie'), 0) as installation")->first();
        $installation = self::cents($row?->installation);

        return ['value' => self::cents($row?->amount), 'unit' => 'cents', 'detail' => 'excl. btw, '.self::count($row?->count).' '.self::plural($row?->count, 'document', 'documenten')
            .', handel '.self::euros(self::cents($row?->amount) - $installation).', installatie '.self::euros($installation).' ('.$label.')'];
    }

    /** @return array{value: int, unit: string, detail: string} */
    private function openQuotes(bool $amounts): array
    {
        $row = DB::table('quotes')->where('tenant_id', $this->tenancy->id())->where('status', 'verzonden')->whereNull('deleted_at')->whereNull('archived_at')
            ->selectRaw('count(*) as count, coalesce(sum(excl_cents), 0) as amount')->first();

        return ['value' => self::count($row?->count), 'unit' => 'count', 'detail' => $amounts ? self::euros($row?->amount).' excl. btw wacht op antwoord' : 'wachten op antwoord'];
    }

    /** @return array{value: int, unit: string, detail: string} */
    private function acceptedQuotes(CarbonImmutable $from, CarbonImmutable $to, string $label, bool $amounts): array
    {
        $row = DB::table('quotes')->where('tenant_id', $this->tenancy->id())->where('status', 'akkoord')->whereNull('deleted_at')->whereNull('archived_at')
            ->where('responded_at', '>=', $from)->where('responded_at', '<', $to)
            ->selectRaw('count(*) as count, coalesce(sum(excl_cents), 0) as amount')->first();

        return ['value' => self::count($row?->count), 'unit' => 'count', 'detail' => $amounts ? self::euros($row?->amount).' excl. btw ('.$label.')' : $label];
    }

    /** @return array{value: int, unit: string, detail: string} */
    private function openWorkOrders(): array
    {
        $row = DB::table('work_orders')->where('tenant_id', $this->tenancy->id())->whereNull('deleted_at')->whereNull('archived_at')->whereIn('status', ['open', 'gepland', 'bezig'])
            ->selectRaw("count(*) as count, count(*) filter (where status = 'open') as unplanned")->first();

        return ['value' => self::count($row?->count), 'unit' => 'count', 'detail' => self::count($row?->unplanned).' nog niet ingepland'];
    }

    /**
     * A shop order that waits for its bank transfer cannot be shipped yet and is no turnover yet, here and in webRevenue:
     * anybody can place one and it does not lapse by itself (Melding: TAK-0660).
     *
     * @return array{value: int, unit: string, detail: string}
     */
    private function newWebOrders(bool $amounts): array
    {
        $row = DB::table('web_orders')->where('tenant_id', $this->tenancy->id())->where('status', 'nieuw')
            ->whereNot(static fn (Builder $query) => WebOrder::awaitingPayment($query)->where('bank_transfer', true))
            ->selectRaw('count(*) as count, coalesce(sum(total_incl_cents), 0) as amount')->first();

        return ['value' => self::count($row?->count), 'unit' => 'count', 'detail' => $amounts ? self::euros($row?->amount).' incl. btw' : 'nog te verzenden'];
    }

    /** @return array{value: int, unit: string, detail: string} */
    private function webRevenue(CarbonImmutable $from, CarbonImmutable $to, string $label): array
    {
        $row = DB::table('web_orders')->where('tenant_id', $this->tenancy->id())->where('status', '<>', 'geannuleerd')
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->whereNot(static fn (Builder $query) => WebOrder::awaitingPayment($query)->where('bank_transfer', true))
            ->selectRaw('count(*) as count, coalesce(sum(total_incl_cents), 0) as amount')->first();

        return ['value' => self::cents($row?->amount), 'unit' => 'cents', 'detail' => 'incl. btw, '.self::count($row?->count).' '.self::plural($row?->count, 'bestelling', 'bestellingen').' ('.$label.')'];
    }

    /**
     * Gross profit and margin of the whole business: the webshop (FIFO cost of the shipped articles, the sales report)
     * plus every work order with a final invoice dated in the period (revenue, material at purchase price and hours at the
     * cost per hour, as the nacalculatie of that work order; a work order counts for its whole invoiced amount). What has
     * no known cost price stays out of profit and margin and is mentioned in the detail: webshop sales without a purchase
     * price, work orders with missing cost prices, and invoices that belong to neither (loose invoices, deposits). Nothing
     * is guessed.
     *
     * @return array{value: int, unit: string, detail: string}
     */
    private function profit(string $key, string $from, string $to, string $label): array
    {
        ['kinds' => $kinds, 'unknown' => $unknown] = $this->profitFigures($from, $to);
        $profit = $kinds['handel']['profit'] + $kinds['installatie']['profit'];
        $revenue = $kinds['handel']['revenue'] + $kinds['installatie']['revenue'];
        $hint = $unknown === [] ? '' : ', niet meegeteld: '.implode(', ', $unknown);
        if ($key === 'marge') {
            return ['value' => $revenue > 0 ? (int) round($profit * 10000 / $revenue) : 0, 'unit' => 'percent', 'detail' => ($revenue > 0 ? 'van de omzet met bekende kostprijs, handel '.self::percent($kinds['handel']).', installatie '.self::percent($kinds['installatie']) : 'nog geen bekende kostprijs').$hint.' ('.$label.')'];
        }

        return ['value' => $profit, 'unit' => 'cents', 'detail' => 'excl. btw, zonder verzendkosten, handel '.self::euros($kinds['handel']['profit']).', installatie '.self::euros($kinds['installatie']['profit']).$hint.' ('.$label.')'];
    }

    /**
     * The profit and the revenue with a known cost price per kind (Handel = delivered orders, Installatie = work orders,
     * ADR 0172) and the not-counted remarks of a period. Computed once per period for both tiles (the sales report is a
     * heavy build); the Excel of "Resultaat per project" uses it too.
     *
     * @return KindFigures
     */
    public function profitFigures(string $from, string $to): array
    {
        if (isset($this->profitCache[$from.'|'.$to])) {
            return $this->profitCache[$from.'|'.$to];
        }
        $report = app(SalesReport::class)->build($from, $to, 'month');
        $web = $report['totals'];
        $unknown = [];
        if ($report['truncated']) {
            $unknown[] = 'de webshoprapportage is afgekapt (te veel regels)';
        }
        $installation = ['profit' => 0, 'revenue' => 0];
        if ($web['unknown_qty'] > 0) {
            $unknown[] = rtrim(rtrim(number_format($web['unknown_qty'], 3, ',', '.'), '0'), ',').' webshopstuks zonder inkoopprijs';
        }
        $tenantId = $this->tenancy->id();
        $invoices = DB::table('invoices')->where('tenant_id', $tenantId)->whereIn('status', ['definitief', 'betaald'])->whereBetween('invoice_date', [$from, $to]);
        $workOrderIds = (clone $invoices)->whereNotNull('work_order_id')->distinct()->limit(self::PROFIT_WORK_ORDERS + 1)->pluck('work_order_id')->all();
        if (count($workOrderIds) > self::PROFIT_WORK_ORDERS) {
            $workOrderIds = array_slice($workOrderIds, 0, self::PROFIT_WORK_ORDERS);
            $unknown[] = 'de werkorders zijn afgekapt (meer dan '.self::PROFIT_WORK_ORDERS.')';
        }
        $incomplete = 0;
        $costing = app(WorkOrderCosting::class);
        foreach ($costing->forMany(array_values(WorkOrder::query()->select(WorkOrder::COLUMNS)->whereIn('id', $workOrderIds)->get()->all())) as $result) {
            if ($result['invoiced']['count'] === 0 || ! $result['cost']['complete']) {
                $incomplete++;

                continue;
            }
            $installation['profit'] += $result['margin_cents'];
            $installation['revenue'] += $result['revenue_cents'];
        }
        if ($incomplete > 0) {
            $unknown[] = $incomplete.' '.self::plural($incomplete, 'werkorder', 'werkorders').' zonder volledige kostprijs';
        }
        $other = (clone $invoices)->whereNull('work_order_id')->whereNull('web_order_id')->whereNull('deposit')
            ->selectRaw('coalesce(sum(excl_cents), 0) as amount, count(*) as count')->first();
        if (self::count($other?->count) > 0) {
            $unknown[] = self::euros($other?->amount).' aan overige facturen zonder kostprijs';
        }

        return $this->profitCache[$from.'|'.$to] = [
            'kinds' => ['handel' => ['profit' => $web['profit_cents'], 'revenue' => $web['known_revenue_cents']], 'installatie' => $installation], 'unknown' => $unknown,
        ];
    }

    /** @return array{value: int, unit: string, detail: string} */
    private function belowMinimum(): array
    {
        $count = DB::table('stock_levels as level')->join('articles as article', 'article.id', '=', 'level.article_id')
            ->where('level.tenant_id', $this->tenancy->id())->where('article.tenant_id', $this->tenancy->id())
            ->whereNull('article.archived_at')->where('article.is_group', false)->where('article.stock_managed', true)->where('article.phase_out', false)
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

    /**
     * The margin of a kind as `12,5%`, or a dash without revenue.
     *
     * @param  KindFigure  $figure
     */
    private static function percent(array $figure): string
    {
        return $figure['revenue'] > 0 ? number_format($figure['profit'] * 100 / $figure['revenue'], 1, ',', '.').'%' : '–';
    }

    private static function plural(mixed $count, string $one, string $many): string
    {
        return self::count($count) === 1 ? $one : $many;
    }
}
