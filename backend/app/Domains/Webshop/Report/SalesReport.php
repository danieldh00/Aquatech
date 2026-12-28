<?php

namespace App\Domains\Webshop\Report;

use App\Domains\Articles\Article;
use App\Domains\Articles\Category;
use App\Domains\Orderpick\Shipment;
use App\Domains\Orderpick\ShipmentLine;
use App\Domains\Stock\StockCostEntry;
use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockMovement;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Domains\Webshop\Returns\WebReturn;
use App\Domains\Webshop\Returns\WebReturnLine;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Generator;
use Illuminate\Support\Collection;

/**
 * The sales report of the webshop (Verkoop > Webshopbestellingen > Rapportage, as in the old application): revenue of
 * the articles excl. VAT without shipping costs, the purchase value from the FIFO layers (a sale keeps the price of
 * the batch it came from, freight included), gross profit and margin, per period, per article and per category.
 * Revenue comes from the shipments (a line counts when it left, at the moment of the shipment); a completed return
 * takes its revenue off, and its purchase value too when the goods went back on stock. A sale without a known purchase
 * price counts as "unknown": it stays out of profit and margin, nothing is guessed. An article without stock keeping has no
 * movements, so its sales and returns use the cost price of the article now (Melding: TAK-0446). Money in cents.
 *
 * @phpstan-type Figures array{revenue_cents: int, cost_cents: int, known_revenue_cents: int, qty: float, unknown_qty: float, profit_cents: int, margin_pct: float|null}
 * @phpstan-type SeriesRow array{start: string, revenue_cents: int, cost_cents: int, known_revenue_cents: int, qty: float, unknown_qty: float, profit_cents: int, margin_pct: float|null}
 * @phpstan-type ItemRow array{article_id: string|null, code: string, name: string, category: string, revenue_cents: int, cost_cents: int, known_revenue_cents: int, qty: float, unknown_qty: float, profit_cents: int, margin_pct: float|null}
 * @phpstan-type CategoryRow array{name: string, revenue_cents: int, cost_cents: int, known_revenue_cents: int, qty: float, unknown_qty: float, profit_cents: int, margin_pct: float|null}
 * @phpstan-type Totals array{revenue_cents: int, cost_cents: int, known_revenue_cents: int, qty: float, unknown_qty: float, profit_cents: int, margin_pct: float|null, orders: int, return_lines: int}
 * @phpstan-type Report array{from: string, to: string, interval: string, truncated: bool, totals: Totals, series: list<SeriesRow>, items: list<ItemRow>, categories: list<CategoryRow>, stock: array{value_cents: int, unknown_items: int}}
 * @phpstan-type Raw array{revenue_cents: int, cost_cents: int, known_revenue_cents: int, qty: float, unknown_qty: float}
 * @phpstan-type Line array{date: string, article_id: string|null, code: string, name: string, order_id: string, qty: float, revenue_cents: int, cost_cents: int, known_revenue_cents: int, unknown_qty: float, return: bool}
 * @phpstan-type SoldLine object{id: string, article_id: string|null, base_code: string, name: string, stock_per: int, unit_excl_cents: int}
 * @phpstan-type Movement object{id: string, article_id: string, source: string}
 */
final class SalesReport
{
    public const string TIME_ZONE = 'Europe/Amsterdam';

    /** Longest period in days. */
    public const int MAX_DAYS = 3 * 366;

    /** Most sale lines read in one go. */
    private const int MAX_LINES = 50000;

    private const int CHUNK = 500;

    public const array INTERVALS = ['day', 'week', 'month'];

    public function __construct(private readonly StockLedger $ledger) {}

    /**
     * @return Report
     */
    public function build(string $from, string $to, ?string $interval): array
    {
        $zone = new DateTimeZone(self::TIME_ZONE);
        $start = CarbonImmutable::parse($from.' 00:00:00', $zone)->startOfDay();
        $end = CarbonImmutable::parse($to.' 00:00:00', $zone)->addDay()->startOfDay();
        $days = (int) $start->diffInDays($end);
        $interval ??= $days <= 62 ? 'day' : ($days <= 182 ? 'week' : 'month');

        $truncated = false;
        // Query bounds as UTC moments: a bound in Amsterdam time is bound as its local clock string and read as UTC (1 or 2 hours off).
        // Added up while reading, so the memory it takes does not grow with the number of orders in the period.
        $all = (function () use ($start, $end, &$truncated): Generator {
            yield from $this->saleLines($start->utc(), $end->utc(), $truncated);
            yield from $this->returnLines($start->utc(), $end->utc());
        })();

        $totals = self::bucket();
        /** @var array<string, Raw> $series */
        $series = [];
        foreach (self::bucketStarts($from, $to, $interval) as $periodStart) {
            $series[$periodStart] = self::bucket();
        }
        /** @var array<string, array{article_id: string|null, code: string, name: string, sum: Raw}> $items */
        $items = [];
        $periods = [];
        $orders = [];
        $returnLines = 0;
        foreach ($all as $line) {
            $date = $line['date'];
            $itemKey = $line['article_id'] ?? 'code:'.$line['code'];
            $items[$itemKey] ??= ['article_id' => $line['article_id'], 'code' => $line['code'], 'name' => $line['name'], 'sum' => self::bucket()];
            $periodStart = $periods[$date] ??= self::bucketOf($date, $interval);
            $series[$periodStart] ??= self::bucket();
            self::add($totals, $line);
            self::add($series[$periodStart], $line);
            self::add($items[$itemKey]['sum'], $line);
            if ($line['return']) {
                $returnLines++;
            } else {
                $orders[$line['order_id']] = true;
            }
        }

        $names = $this->articleInfo(array_values(array_filter(array_column($items, 'article_id'))));
        /** @var array<string, Raw> $categories */
        $categories = [];
        $itemRows = [];
        foreach ($items as $item) {
            $info = $item['article_id'] === null ? null : ($names[$item['article_id']] ?? null);
            $category = $info['category'] ?? 'Zonder categorie';
            $categories[$category] ??= self::bucket();
            self::add($categories[$category], $item['sum']);
            $itemRows[] = [
                'article_id' => $item['article_id'], 'code' => $item['code'], 'name' => $info['name'] ?? $item['name'], 'category' => $category,
                ...$item['sum'], ...self::figures($item['sum']),
            ];
        }
        $categoryRows = [];
        foreach ($categories as $name => $sum) {
            $categoryRows[] = ['name' => (string) $name, ...$sum, ...self::figures($sum)];
        }
        $seriesRows = [];
        ksort($series);
        foreach ($series as $periodStart => $sum) {
            $seriesRows[] = ['start' => (string) $periodStart, ...$sum, ...self::figures($sum)];
        }
        usort($itemRows, self::byProfit(...));
        usort($categoryRows, self::byProfit(...));

        return [
            'from' => $from,
            'to' => $to,
            'interval' => $interval,
            'truncated' => $truncated,
            'totals' => [...$totals, ...self::figures($totals), 'orders' => count($orders), 'return_lines' => $returnLines],
            'series' => $seriesRows,
            'items' => $itemRows,
            'categories' => $categoryRows,
            'stock' => $this->stockValue(),
        ];
    }

    /**
     * The most profit first, then the most revenue.
     *
     * @param  array{profit_cents: int, revenue_cents: int}  $left
     * @param  array{profit_cents: int, revenue_cents: int}  $right
     */
    private static function byProfit(array $left, array $right): int
    {
        return $right['profit_cents'] <=> $left['profit_cents'] ?: $right['revenue_cents'] <=> $left['revenue_cents'];
    }

    /**
     * The sold lines of the period, read per chunk of shipments.
     *
     * @return Generator<int, Line>
     */
    private function saleLines(CarbonImmutable $start, CarbonImmutable $end, bool &$truncated): Generator
    {
        $read = 0;
        $chunks = Shipment::query()->select(['id', 'web_order_id', 'created_at'])->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->orderBy('created_at')->orderBy('id')->limit(self::MAX_LINES + 1)->cursor()->chunk(self::CHUNK);
        foreach ($chunks as $shipments) {
            $read += $shipments->count();
            if ($read > self::MAX_LINES) {
                $truncated = true;
                $shipments = $shipments->take($shipments->count() - 1);
            }
            yield from $this->linesOf(array_values($shipments->all()), $start);
        }
    }

    /**
     * @param  list<Shipment>  $shipments
     * @return list<Line>
     */
    private function linesOf(array $shipments, CarbonImmutable $start): array
    {
        $shipmentById = [];
        $dates = [];
        foreach ($shipments as $shipment) {
            $shipmentById[$shipment->id] = $shipment;
            $dates[$shipment->id] = self::day($shipment->created_at ?? $start);
        }
        $shipmentLines = ShipmentLine::query()->select(['shipment_id', 'web_order_line_id', 'qty'])->whereIn('shipment_id', array_keys($shipmentById))->toBase()->get()->all();
        $lineIds = [];
        foreach ($shipmentLines as $row) {
            /** @var object{shipment_id: string, web_order_line_id: string, qty: int} $row */
            $lineIds[$row->web_order_line_id] = true;
        }
        $orderLines = $this->orderLines(array_keys($lineIds));
        $orderNumbers = $this->orders(array_values(array_unique(array_map(static fn (Shipment $shipment): string => $shipment->web_order_id, $shipments))));
        $costs = $this->issueCosts(array_values($orderNumbers));
        $looseCosts = $this->looseCosts($orderLines);

        $lines = [];
        foreach ($shipmentLines as $row) {
            /** @var object{shipment_id: string, web_order_line_id: string, qty: int} $row */
            $orderLine = $orderLines[$row->web_order_line_id] ?? null;
            $shipment = $shipmentById[$row->shipment_id] ?? null;
            $order = $shipment === null ? null : ($orderNumbers[$shipment->web_order_id] ?? null);
            if ($orderLine === null || $shipment === null || $order === null || $order === '') {
                continue;
            }
            $revenue = $row->qty * $orderLine->unit_excl_cents;
            $unit = $orderLine->article_id === null ? null : ($costs[$order.'|'.$orderLine->article_id] ?? $looseCosts[$orderLine->article_id] ?? null);
            $baseQty = $row->qty * max(1, $orderLine->stock_per);
            $lines[] = [
                'date' => $dates[$shipment->id], 'article_id' => $orderLine->article_id, 'code' => $orderLine->base_code, 'name' => $orderLine->name,
                'order_id' => $shipment->web_order_id, 'qty' => (float) $baseQty, 'revenue_cents' => $revenue,
                'cost_cents' => $unit === null ? 0 : (int) round($unit * $baseQty), 'known_revenue_cents' => $unit === null ? 0 : $revenue,
                'unknown_qty' => $unit === null ? (float) $baseQty : 0.0, 'return' => false,
            ];
        }

        return $lines;
    }

    /**
     * The completed returns of the period as negative lines: revenue off (always off the profit too, the goods are refunded), and the purchase value back only when the goods were restocked; a return that is not restocked therefore lowers the profit by its revenue.
     *
     * @return Generator<int, Line>
     */
    private function returnLines(CarbonImmutable $start, CarbonImmutable $end): Generator
    {
        $chunks = WebReturn::query()->select(['id', 'web_order_id', 'number', 'restocked', 'completed_at'])
            ->where('status', WebReturn::COMPLETED)->where('completed_at', '>=', $start)->where('completed_at', '<', $end)->orderBy('completed_at')->orderBy('id')->cursor()->chunk(self::CHUNK);
        foreach ($chunks as $returns) {
            yield from $this->returnLinesOf(array_values($returns->all()), $start);
        }
    }

    /**
     * @param  list<WebReturn>  $completed
     * @return list<Line>
     */
    private function returnLinesOf(array $completed, CarbonImmutable $start): array
    {
        $returns = (new Collection($completed))->keyBy('id');
        $rows = WebReturnLine::query()->select(['web_return_id', 'web_order_line_id', 'qty'])->whereIn('web_return_id', $returns->keys()->all())->where('qty', '>', 0)->get();
        $orderLines = $this->orderLines(array_values($rows->map(static fn (WebReturnLine $row): string => $row->web_order_line_id)->unique()->all()));
        $orderNumbers = $this->orders(array_values($returns->map(static fn (WebReturn $return): string => $return->web_order_id)->unique()->all()));
        $saleCosts = $this->issueCosts(array_values($orderNumbers));
        $looseCosts = $this->looseCosts($orderLines);
        $restock = $this->returnCosts(array_values($returns->filter(static fn (WebReturn $return): bool => $return->restocked === true)->map(static fn (WebReturn $return): string => $return->number)->all()));
        $lines = [];
        foreach ($rows as $row) {
            $orderLine = $orderLines[$row->web_order_line_id] ?? null;
            $return = $returns[$row->web_return_id] ?? null;
            if ($orderLine === null || $return === null) {
                continue;
            }
            $revenue = -$row->qty * $orderLine->unit_excl_cents;
            $baseQty = $row->qty * max(1, $orderLine->stock_per);
            $key = $orderLine->article_id === null ? null : ($orderNumbers[$return->web_order_id] ?? '').'|'.$orderLine->article_id;
            // Known only when the original sale had a known purchase price (that sale counted its revenue as known).
            $looseCost = $orderLine->article_id === null ? null : ($looseCosts[$orderLine->article_id] ?? null);
            $saleKnown = $key !== null && (isset($saleCosts[$key]) || $looseCost !== null);
            $unit = $orderLine->article_id === null ? null : ($restock[$return->number.'|'.$orderLine->article_id] ?? ($return->restocked === true ? $looseCost : null));
            $lines[] = [
                'date' => self::day($return->completed_at ?? $start), 'article_id' => $orderLine->article_id, 'code' => $orderLine->base_code, 'name' => $orderLine->name,
                'order_id' => $return->web_order_id, 'qty' => (float) -$baseQty, 'revenue_cents' => $revenue,
                'cost_cents' => $unit === null ? 0 : -(int) round($unit * $baseQty), 'known_revenue_cents' => $saleKnown ? $revenue : 0,
                'unknown_qty' => 0.0, 'return' => true,
            ];
        }

        return $lines;
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, SoldLine>
     */
    private function orderLines(array $ids): array
    {
        $found = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach (WebOrderLine::query()->select(['id', 'article_id', 'base_code', 'name', 'stock_per', 'unit_excl_cents'])->whereIn('id', $chunk)->toBase()->get() as $line) {
                /** @var SoldLine $line */
                $found[$line->id] = $line;
            }
        }

        return $found;
    }

    /**
     * The cost price per unit (purchase price plus freight) of the articles without stock keeping; one without a purchase
     * price is left out (unknown).
     *
     * @param  array<string, SoldLine>  $orderLines
     * @return array<string, int>
     */
    private function looseCosts(array $orderLines): array
    {
        $articleIds = array_values(array_unique(array_filter(array_column($orderLines, 'article_id'))));
        $costs = [];
        foreach (array_chunk($articleIds, self::CHUNK) as $chunk) {
            foreach (Article::query()->select(['id', 'cost_price_cents', 'transport_cost_cents'])->whereIn('id', $this->ledger->untracked($chunk))->get() as $article) {
                $cost = Article::landedCost($article->cost_price_cents, $article->transport_cost_cents);
                if ($cost !== null) {
                    $costs[$article->id] = $cost;
                }
            }
        }

        return $costs;
    }

    /**
     * The number of each order that is not cancelled.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    private function orders(array $ids): array
    {
        $numbers = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach (WebOrder::query()->select(['id', 'number'])->whereIn('id', $chunk)->where('status', '!=', WebOrder::CANCELLED)->get() as $order) {
                $numbers[$order->id] = $order->number;
            }
        }

        return $numbers;
    }

    /**
     * Cost per base unit (purchase price plus freight) of what went out for each order and article, from the FIFO
     * entries of the issue movements `webshop:<number>`; an article with an entry without a price is left out (unknown).
     *
     * @param  list<string>  $numbers
     * @return array<string, float>
     */
    private function issueCosts(array $numbers): array
    {
        return $this->unitCosts(array_map(static fn (string $number): string => 'webshop:'.$number, $numbers), StockMovement::ISSUE, 'webshop:');
    }

    /**
     * @param  list<string>  $numbers
     * @return array<string, float>
     */
    private function returnCosts(array $numbers): array
    {
        if ($numbers === []) {
            return [];
        }
        $movements = [];
        foreach (array_chunk($numbers, self::CHUNK) as $chunk) {
            foreach (StockMovement::query()->select(['id', 'article_id', 'source'])->where('kind', StockMovement::RETURN)->whereIn('source', array_map(static fn (string $number): string => 'retour:'.$number, $chunk))->get() as $movement) {
                $movements[$movement->id] = $movement;
            }
        }
        $costs = [];
        foreach (array_chunk(array_keys($movements), self::CHUNK) as $chunk) {
            foreach (StockLayer::query()->select(['movement_id', 'quantity', 'unit_cost_cents', 'freight_cents'])->whereIn('movement_id', $chunk)->get() as $layer) {
                $movement = $layer->movement_id === null ? null : ($movements[$layer->movement_id] ?? null);
                if ($movement === null || $layer->unit_cost_cents === null) {
                    continue;
                }
                $quantity = (float) $layer->quantity;
                $costs[substr($movement->source, 7).'|'.$movement->article_id] = $layer->unit_cost_cents + ($quantity > 0 ? ($layer->freight_cents ?? 0) / $quantity : 0);
            }
        }

        return $costs;
    }

    /**
     * @param  list<string>  $sources  movement sources
     * @return array<string, float> `<source without prefix>|<article>` => cents per unit
     */
    private function unitCosts(array $sources, string $kind, string $prefix): array
    {
        $movements = [];
        foreach (array_chunk($sources, self::CHUNK) as $chunk) {
            foreach (StockMovement::query()->select(['id', 'article_id', 'source'])->where('kind', $kind)->whereIn('source', $chunk)->toBase()->get() as $movement) {
                /** @var Movement $movement */
                $movements[$movement->id] = $movement;
            }
        }
        $quantity = [];
        $cost = [];
        $unknown = [];
        foreach (array_chunk(array_keys($movements), self::CHUNK) as $chunk) {
            foreach (StockCostEntry::query()->select(['movement_id', 'quantity', 'unit_cost_cents', 'freight_cents'])->whereIn('movement_id', $chunk)->toBase()->get() as $entry) {
                /** @var object{movement_id: string, quantity: string, unit_cost_cents: int|null, freight_cents: int|null} $entry */
                $movement = $movements[$entry->movement_id] ?? null;
                if ($movement === null) {
                    continue;
                }
                $key = substr($movement->source, strlen($prefix)).'|'.$movement->article_id;
                $taken = abs((float) $entry->quantity);
                if ($entry->unit_cost_cents === null) {
                    $unknown[$key] = true;

                    continue;
                }
                $quantity[$key] = ($quantity[$key] ?? 0.0) + $taken;
                $cost[$key] = ($cost[$key] ?? 0.0) + $taken * $entry->unit_cost_cents + abs($entry->freight_cents ?? 0);
            }
        }
        $units = [];
        foreach ($quantity as $key => $taken) {
            if ($taken > 0 && ! isset($unknown[$key])) {
                $units[$key] = $cost[$key] / $taken;
            }
        }

        return $units;
    }

    /**
     * Name and deepest category of articles.
     *
     * @param  list<string>  $ids
     * @return array<string, array{name: string, category: string}>
     */
    private function articleInfo(array $ids): array
    {
        $categories = [];
        foreach (Category::query()->select(['id', 'name'])->get() as $category) {
            $categories[$category->id] = $category->name;
        }
        $info = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach (Article::query()->select(['id', 'name', 'category_id'])->whereIn('id', $chunk)->get() as $article) {
                $info[$article->id] = ['name' => $article->name, 'category' => $article->category_id === null ? 'Zonder categorie' : ($categories[$article->category_id] ?? 'Zonder categorie')];
            }
        }

        return $info;
    }

    /**
     * What the stock is worth now at FIFO purchase price (layers with a price), and the number of articles with stock
     * left in layers without one.
     *
     * @return array{value_cents: int, unknown_items: int}
     */
    private function stockValue(): array
    {
        $value = 0.0;
        $unknown = [];
        foreach (StockLayer::query()->select(['article_id', 'quantity', 'remaining', 'unit_cost_cents', 'freight_cents'])->where('remaining', '>', 0)->cursor() as $layer) {
            if ($layer->unit_cost_cents === null) {
                $unknown[$layer->article_id] = true;

                continue;
            }
            $quantity = (float) $layer->quantity;
            $value += (float) $layer->remaining * $layer->unit_cost_cents + ($quantity > 0 ? ($layer->freight_cents ?? 0) * (float) $layer->remaining / $quantity : 0);
        }

        return ['value_cents' => (int) round($value), 'unknown_items' => count($unknown)];
    }

    /**
     * @return Raw
     */
    private static function bucket(): array
    {
        return ['revenue_cents' => 0, 'cost_cents' => 0, 'known_revenue_cents' => 0, 'qty' => 0.0, 'unknown_qty' => 0.0];
    }

    /**
     * @param  Raw  $bucket
     * @param  Raw  $line
     */
    private static function add(array &$bucket, array $line): void
    {
        $bucket['revenue_cents'] += $line['revenue_cents'];
        $bucket['cost_cents'] += $line['cost_cents'];
        $bucket['known_revenue_cents'] += $line['known_revenue_cents'];
        $bucket['qty'] += $line['qty'];
        $bucket['unknown_qty'] += $line['unknown_qty'];
    }

    /**
     * Profit and margin of a bucket: they count only the revenue with a known purchase price.
     *
     * @param  Raw  $bucket
     * @return array{qty: float, unknown_qty: float, profit_cents: int, margin_pct: float|null}
     */
    private static function figures(array $bucket): array
    {
        $known = $bucket['known_revenue_cents'];
        $profit = $known - $bucket['cost_cents'];

        return [
            'qty' => round($bucket['qty'], 3),
            'unknown_qty' => round($bucket['unknown_qty'], 3),
            'profit_cents' => $profit,
            'margin_pct' => $known !== 0 ? round($profit / $known * 100, 1) : null,
        ];
    }

    private static function day(CarbonImmutable $moment): string
    {
        return $moment->setTimezone(self::TIME_ZONE)->format('Y-m-d');
    }

    /**
     * The start (Y-m-d) of the day, week (Monday) or month a date falls in.
     */
    private static function bucketOf(string $date, string $interval): string
    {
        $day = CarbonImmutable::parse($date);

        return match ($interval) {
            'month' => $day->startOfMonth()->format('Y-m-d'),
            'week' => $day->startOfWeek(CarbonImmutable::MONDAY)->format('Y-m-d'),
            default => $date,
        };
    }

    /**
     * Every period start between two dates, also the periods without sales.
     *
     * @return list<string>
     */
    private static function bucketStarts(string $from, string $to, string $interval): array
    {
        $starts = [];
        $current = CarbonImmutable::parse(self::bucketOf($from, $interval));
        $last = CarbonImmutable::parse($to);
        while ($current <= $last) {
            $starts[] = $current->format('Y-m-d');
            $current = match ($interval) {
                'month' => $current->addMonthNoOverflow(),
                'week' => $current->addWeek(),
                default => $current->addDay(),
            };
        }

        return $starts;
    }
}
