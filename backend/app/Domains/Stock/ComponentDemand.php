<?php

namespace App\Domains\Stock;

use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * What composed products that still have to be made hold of their parts (ADR 0174, Melding: TAK-0373). An order or work
 * order reserves the composed product itself, for the full quantity; what is reserved above the assembled stock has to
 * be made, and that times the quantity per piece is held of each part. This is derived on every read and stored
 * nowhere: it follows an order that changes or is cancelled, an assembly, a count and a changed composition by itself,
 * so a part is never reserved twice or left reserved.
 *
 * The oldest reservation gets the assembled stock, a newer one the pieces that still have to be made.
 */
final class ComponentDemand
{
    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * The held quantity per part in ten-thousandths; a part that nothing holds is left out.
     *
     * @param  list<string>  $articleIds
     * @return array<string, int>
     */
    public function held(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $held = [];
        foreach (DB::query()->fromSub($this->rows(), 'demand')->whereIn('article_id', $articleIds)->groupBy('article_id')->select('article_id')->selectRaw('sum(quantity) as quantity')->get() as $row) {
            /** @var object{article_id: string, quantity: string} $row */
            $held[$row->article_id] = Quantity::parse($row->quantity);
        }

        return $held;
    }

    /**
     * Per part what is held and by which web orders, for the purchase proposal.
     *
     * @return array<string, array{units: int, web_order_ids: list<string>}>
     */
    public function perPart(): array
    {
        $demand = [];
        foreach (DB::query()->fromSub($this->rows(), 'demand')->orderBy('created_at')->get(['article_id', 'web_order_id', 'quantity']) as $row) {
            /** @var object{article_id: string, web_order_id: string|null, quantity: string} $row */
            $entry = $demand[$row->article_id] ?? ['units' => 0, 'web_order_ids' => []];
            $entry['units'] += Quantity::parse($row->quantity);
            if ($row->web_order_id !== null && ! in_array($row->web_order_id, $entry['web_order_ids'], true)) {
                $entry['web_order_ids'][] = $row->web_order_id;
            }
            $demand[$row->article_id] = $entry;
        }

        return $demand;
    }

    /**
     * What is held of one part, or (null) of every part, per order or work order and composed product; newest change first.
     *
     * @return list<array{article_id: string, composed_id: string, work_order_id: string|null, web_order_id: string|null, quantity: int, updated_at: CarbonImmutable|null}>
     */
    public function ofPart(?string $articleId): array
    {
        $rows = [];
        foreach (DB::query()->fromSub($this->rows(), 'demand')->when($articleId !== null, fn (Builder $query) => $query->where('article_id', $articleId))->orderByDesc('updated_at')->orderBy('id')->get() as $row) {
            /** @var object{article_id: string, composed_id: string, work_order_id: string|null, web_order_id: string|null, quantity: string, updated_at: string|null} $row */
            $rows[] = [
                'article_id' => $row->article_id, 'composed_id' => $row->composed_id, 'work_order_id' => $row->work_order_id, 'web_order_id' => $row->web_order_id,
                'quantity' => Quantity::parse($row->quantity), 'updated_at' => $row->updated_at === null ? null : CarbonImmutable::parse($row->updated_at),
            ];
        }

        return $rows;
    }

    /**
     * One row per reservation of a composed product and part that is kept in stock, with the held quantity (four decimals). The running total
     * over the reservations, oldest first, tells which pieces the assembled stock covers.
     */
    public function rows(): Builder
    {
        $tenant = $this->tenancy->id();
        $running = DB::table('stock_reservations as r')
            ->leftJoin('stock_levels as l', static fn (JoinClause $join): JoinClause => $join->on('l.article_id', '=', 'r.article_id')->on('l.tenant_id', '=', 'r.tenant_id'))
            ->where('r.tenant_id', $tenant)
            ->whereIn('r.article_id', DB::table('article_components')->where('tenant_id', $tenant)->select('article_id'))
            ->select(['r.id', 'r.article_id', 'r.work_order_id', 'r.web_order_id', 'r.created_at', 'r.updated_at'])
            ->selectRaw('least(r.quantity, sum(r.quantity) over (partition by r.article_id order by r.created_at, r.id) - greatest(0, coalesce(l.on_hand, 0))) as to_make');

        return DB::query()->fromSub($running, 'reserved')
            ->join('article_components as c', 'c.article_id', '=', 'reserved.article_id')
            ->join('articles as part', 'part.id', '=', 'c.component_id')
            ->where('c.tenant_id', $tenant)
            ->where('part.tenant_id', $tenant)
            ->where('part.stock_managed', true)
            ->where('reserved.to_make', '>', 0)
            ->select(['reserved.id', 'c.component_id as article_id', 'c.article_id as composed_id', 'reserved.work_order_id', 'reserved.web_order_id', 'reserved.created_at', 'reserved.updated_at'])
            ->selectRaw('round(reserved.to_make * c.quantity, 4) as quantity');
    }

    /**
     * SQL for the held quantity of the article of `levels`, for the conditions of StockDirectory.
     *
     * @return literal-string
     */
    public static function heldSql(): string
    {
        return '(select coalesce(sum(round(greatest(0, made.reserved - greatest(0, coalesce(cl.on_hand, 0))) * c.quantity, 4)), 0)'
            .' from article_components c'
            .' cross join lateral (select coalesce(sum(cr.quantity), 0) as reserved from stock_reservations cr where cr.tenant_id = c.tenant_id and cr.article_id = c.article_id) made'
            .' left join stock_levels cl on cl.tenant_id = c.tenant_id and cl.article_id = c.article_id'
            .' where c.tenant_id = levels.tenant_id and c.component_id = levels.article_id)';
    }
}
