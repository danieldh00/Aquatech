<?php

namespace App\Domains\Stock;

use App\Domains\Purchasing\PurchaseOrder;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Takes over the stock of another Hub: what is on hand and the open purchase layers with their price and freight, not how it
 * came there. Every article gets one movement to the quantity of the other Hub, as a count does, and what was left in the layers
 * of before leaves with a cost line, so the log, the value and the stock on a date keep adding up. Booked directly and not through StockLedger: that
 * refuses an archived article, and guesses a freight.
 *
 * @phpstan-type OpenLayer array{quantity: string, unit_cost_cents: int|null, freight_cents: int|null, freight_source: string, received_at: string}
 * @phpstan-type Stock array{on_hand: string, layers: list<OpenLayer>}
 */
final class StockTakeover
{
    public const string SOURCE = 'overzetten';

    private const string NOTE = 'Voorraad overgenomen uit een andere Hub';

    private const int ROWS_PER_INSERT = 500;

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * The stock of every article that has any, negative stock too.
     *
     * @return array<string, Stock> by article id
     */
    public function current(): array
    {
        $stock = [];
        foreach (DB::table('stock_levels')->where('tenant_id', $this->tenancy->id())->where('on_hand', '<>', 0)->orderBy('article_id')->get(['article_id', 'on_hand']) as $level) {
            /** @var object{article_id: string, on_hand: string} $level */
            $stock[$level->article_id] = ['on_hand' => $level->on_hand, 'layers' => []];
        }
        // A layer that was used for a part carries the freight of the part that is left.
        $layers = DB::table('stock_layers')->where('tenant_id', $this->tenancy->id())->where('remaining', '>', 0)
            ->orderBy('article_id')->orderBy('received_at')->orderBy('created_at')->orderBy('id')
            ->selectRaw("article_id, remaining, unit_cost_cents, round(freight_cents * remaining / quantity)::bigint as freight_cents, freight_source, to_char(received_at at time zone 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"') as received_at")->get();
        foreach ($layers as $layer) {
            /** @var object{article_id: string, remaining: string, unit_cost_cents: int|null, freight_cents: int|null, freight_source: string, received_at: string} $layer */
            $stock[$layer->article_id] ??= ['on_hand' => '0.0000', 'layers' => []];
            $stock[$layer->article_id]['layers'][] = [
                'quantity' => $layer->remaining, 'unit_cost_cents' => $layer->unit_cost_cents, 'freight_cents' => $layer->freight_cents,
                // The freight invoice itself stays behind.
                'freight_source' => $layer->freight_source === CostLayers::INVOICE ? CostLayers::MANUAL : $layer->freight_source,
                'received_at' => $layer->received_at,
            ];
        }

        return $stock;
    }

    /**
     * What somebody has to know before this stock is taken over: a count that is not closed is not in the stock yet, and what
     * orders and work orders took off or brought back is. The codes of those articles.
     *
     * @return array{open_counts: int, open_purchase_orders: int, moved_by_documents: list<string>}
     */
    public function notes(): array
    {
        $tenant = $this->tenancy->id();
        $codes = DB::table('articles')->where('tenant_id', $tenant)->whereIn('id', DB::table('stock_movements')->where('tenant_id', $tenant)
            ->whereIn('kind', [StockMovement::ISSUE, StockMovement::RETURN])->select('article_id'))->orderBy('code')->pluck('code')->all();

        return [
            'open_counts' => $this->openCounts(),
            'open_purchase_orders' => DB::table('purchase_orders')->where('tenant_id', $tenant)->whereIn('status', PurchaseOrder::OPEN_STATUSES)->count(),
            'moved_by_documents' => array_values(array_filter($codes, is_string(...))),
        ];
    }

    public function openCounts(): int
    {
        return DB::table('stock_counts')->where('tenant_id', $this->tenancy->id())->where('status', 'tellen')->count();
    }

    /**
     * The articles somebody booked stock for in this Hub after a moment (null = ever).
     *
     * @return list<string> ids
     */
    public function bookedSince(?string $moment): array
    {
        return array_values(array_filter(DB::table('stock_movements')->where('tenant_id', $this->tenancy->id())->where('source', '<>', self::SOURCE)
            ->when($moment !== null, static fn (Builder $query): Builder => $query->where('created_at', '>', $moment))->distinct()->pluck('article_id')->all(), is_string(...)));
    }

    /**
     * Removes the stock records of articles that are about to be deleted, when this class made all of them.
     *
     * @param  list<string>  $articles  ids
     */
    public function forget(array $articles): void
    {
        foreach (array_chunk($articles, self::ROWS_PER_INSERT) as $chunk) {
            $booked = DB::table('stock_movements')->where('tenant_id', $this->tenancy->id())->whereIn('article_id', $chunk)->where('source', '<>', self::SOURCE)->distinct()->pluck('article_id')->all();
            $mine = array_values(array_diff($chunk, array_filter($booked, is_string(...))));
            foreach (['stock_cost_entries', 'stock_layers', 'stock_movements'] as $table) {
                DB::table($table)->where('tenant_id', $this->tenancy->id())->whereIn('article_id', $mine)->delete();
            }
        }
    }

    /**
     * Gives every article the stock of the other Hub; one that is not named there has none. Runs in the transaction of the caller,
     * which holds a lock on the stock tables.
     *
     * @param  array<string, Stock>  $wanted  by article id
     * @param  array<string, Stock>  $before  current() from before the caller wrote the stock rows
     * @return int the number of articles whose stock changed
     */
    public function take(array $wanted, array $before): int
    {
        $none = ['on_hand' => '0.0000', 'layers' => []];
        $now = CarbonImmutable::now();
        $levels = $movements = $layers = $changed = $closing = [];
        foreach (array_keys($wanted + $before) as $article) {
            $to = $wanted[$article] ?? $none;
            $from = $before[$article] ?? $none;
            $levels[] = ['article_id' => $article, 'on_hand' => $to['on_hand']];
            if ($to === $from) {
                continue;
            }
            $changed[] = $article;
            $delta = Quantity::parse($to['on_hand']) - Quantity::parse($from['on_hand']);
            $movement = null;
            // Also without a change of the quantity: a cost line belongs to a movement.
            if ($delta !== 0 || $from['layers'] !== []) {
                $movement = $closing[$article] = Str::uuid7()->toString();
                $movements[] = ['id' => $movement, 'article_id' => $article, 'kind' => StockMovement::COUNT, 'quantity' => Quantity::forDatabase($delta),
                    'balance' => $to['on_hand'], 'source' => self::SOURCE, 'note' => self::NOTE, 'created_at' => $now];
            }
            foreach ($to['layers'] as $layer) {
                $layers[] = ['id' => Str::uuid7()->toString(), 'article_id' => $article, 'movement_id' => $movement, 'received_at' => $layer['received_at'],
                    'quantity' => $layer['quantity'], 'remaining' => $layer['quantity'], 'unit_cost_cents' => $layer['unit_cost_cents'], 'source' => StockMovement::COUNT,
                    'freight_cents' => $layer['freight_cents'], 'freight_source' => $layer['freight_source'], 'created_at' => $now];
            }
        }
        foreach (array_chunk($levels, self::ROWS_PER_INSERT) as $chunk) {
            DB::update('update stock_levels set on_hand = new.on_hand from jsonb_to_recordset(?::jsonb) as new (article_id uuid, on_hand numeric) where stock_levels.article_id = new.article_id and tenant_id = ?',
                [json_encode($chunk, JSON_THROW_ON_ERROR), $this->tenancy->id()]);
        }
        $entries = [];
        foreach (array_chunk($changed, self::ROWS_PER_INSERT) as $chunk) {
            array_push($entries, ...$this->costLines($chunk, $closing, $now));
            DB::table('stock_layers')->where('tenant_id', $this->tenancy->id())->whereIn('article_id', $chunk)->where('remaining', '>', 0)->update(['remaining' => 0]);
        }
        foreach (['stock_movements' => $movements, 'stock_cost_entries' => $entries, 'stock_layers' => $layers] as $table => $rows) {
            foreach (array_chunk($rows, self::ROWS_PER_INSERT) as $chunk) {
                DB::table($table)->insert(array_map(fn (array $row): array => [...$row, 'tenant_id' => $this->tenancy->id()], $chunk));
            }
        }

        return count($changed);
    }

    /**
     * What leaves the open layers of these articles, as CostLayers writes it for a normal decrease.
     *
     * @param  list<string>  $articles  ids
     * @param  array<string, string>  $movements  by article id
     * @return list<array<string, mixed>>
     */
    private function costLines(array $articles, array $movements, CarbonImmutable $now): array
    {
        $lines = [];
        foreach (DB::table('stock_layers')->where('tenant_id', $this->tenancy->id())->whereIn('article_id', $articles)->where('remaining', '>', 0)
            ->selectRaw('id, article_id, -remaining as quantity, unit_cost_cents, -round(freight_cents * remaining / quantity)::bigint as freight_cents')->get() as $layer) {
            /** @var object{id: string, article_id: string, quantity: string, unit_cost_cents: int|null, freight_cents: int|null} $layer */
            $lines[] = ['id' => Str::uuid7()->toString(), 'movement_id' => $movements[$layer->article_id], 'article_id' => $layer->article_id, 'layer_id' => $layer->id,
                'quantity' => $layer->quantity, 'unit_cost_cents' => $layer->unit_cost_cents, 'freight_cents' => $layer->freight_cents, 'created_at' => $now];
        }

        return $lines;
    }

    /**
     * The numbers to compare two Hubs by.
     *
     * @param  array<string, Stock>  $stock
     * @return array{articles: int, pieces: string, value_cents: int, negative: int}
     */
    public static function totals(array $stock): array
    {
        $pieces = 0;
        $value = 0.0;
        $articles = $negative = 0;
        foreach ($stock as $one) {
            $onHand = Quantity::parse($one['on_hand']);
            $pieces += $onHand;
            $articles += $onHand === 0 ? 0 : 1;
            $negative += $onHand < 0 ? 1 : 0;
            foreach ($one['layers'] as $layer) {
                $value += $layer['unit_cost_cents'] === null ? 0 : Quantity::parse($layer['quantity']) * $layer['unit_cost_cents'] / Quantity::SCALE + ($layer['freight_cents'] ?? 0);
            }
        }

        return ['articles' => $articles, 'pieces' => Quantity::format($pieces), 'value_cents' => (int) round($value), 'negative' => $negative];
    }
}
