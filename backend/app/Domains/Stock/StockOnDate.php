<?php

namespace App\Domains\Stock;

use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The stock and its value at the end of a day (Melding: TAK-0543), for the year figures. Nothing is stored for it: the
 * quantity is what is on hand now minus what moved after that day, and the value is what was still in each layer then,
 * at the price the layer has now (a price from an invoice that came later is the right one), freight included.
 *
 * Three things leave a layer without a cost line, and count here at the moment they happened: a receipt that first fills
 * a shortage (at once), a count with its own layers (closes the older layers), and old differences (from the start).
 * Opening stock gets its layer at the first booking, but was there before.
 */
final class StockOnDate
{
    /** What was still in the layers of each article; `:until` is the first moment that no longer counts. */
    private const string LAYERS = <<<'SQL'
        select s.article_id, s.unit_cost_cents, s.freight_cents, s.quantity,
            greatest(0, s.initial - s.used_before
                - case when s.closed_at is null or s.closed_at < :until1 then s.initial - s.remaining - s.used else 0 end) as remaining
        from (
            select l.article_id, l.unit_cost_cents, l.freight_cents, l.quantity, l.remaining,
                case when m.balance < l.quantity then greatest(0, m.balance) else l.quantity end as initial,
                coalesce(e.used, 0) as used, coalesce(e.used_before, 0) as used_before,
                (select min(c.created_at) from stock_layers c
                    where c.tenant_id = l.tenant_id and c.article_id = l.article_id and c.source = 'telling' and c.id <> l.id and c.created_at >= l.created_at
                        and (e.booked_in is true or c.movement_id is distinct from l.movement_id)
                        and not exists (select 1 from stock_cost_entries x where x.tenant_id = c.tenant_id and x.layer_id = c.id and x.quantity > 0)) as closed_at
            from stock_layers l
            left join stock_movements m on m.tenant_id = l.tenant_id and m.id = l.movement_id
            left join lateral (
                select -sum(quantity) filter (where quantity < 0) as used, -sum(quantity) filter (where quantity < 0 and created_at < :until2) as used_before,
                    bool_or(quantity > 0) as booked_in
                from stock_cost_entries where tenant_id = l.tenant_id and layer_id = l.id
            ) e on true
            where l.tenant_id = :tenant and (l.created_at < :until3 or l.source = 'beginstand')
        ) s
        SQL;

    public function __construct(private readonly Tenancy $tenancy) {}

    /** The first moment after a day in the Netherlands. */
    public static function endOf(CarbonImmutable $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day->format('Y-m-d'), 'Europe/Amsterdam')->addDay()->utc();
    }

    /** Ids of the articles that had stock then, archived ones included. */
    public function withStock(CarbonImmutable $until): Builder
    {
        return DB::query()->fromSub($this->quantityQuery($until), 'then')->where('on_hand', '<>', 0)->select('article_id');
    }

    /**
     * What was on hand per article, in ten-thousandths.
     *
     * @param  list<string>  $articleIds
     * @return array<string, int>
     */
    public function quantities(array $articleIds, CarbonImmutable $until): array
    {
        $quantities = [];
        foreach ($articleIds === [] ? [] : $this->quantityQuery($until)->whereIn('levels.article_id', $articleIds)->get() as $row) {
            /** @var object{article_id: string, on_hand: string} $row */
            $quantities[$row->article_id] = Quantity::parse($row->on_hand);
        }

        return $quantities;
    }

    /**
     * The value per article (cents) and the quantity without a price.
     *
     * @return array<string, array{value_cents: int, unknown: int}>
     */
    public function values(CarbonImmutable $until): array
    {
        $values = [];
        foreach (DB::select('select article_id, '.self::sums().' from ('.self::LAYERS.') t where remaining > 0 group by article_id', $this->bindings($until)) as $row) {
            /** @var object{article_id: string, value: string, unknown: string} $row */
            $values[$row->article_id] = ['value_cents' => (int) round((float) $row->value), 'unknown' => Quantity::parse($row->unknown)];
        }

        return $values;
    }

    /**
     * The value of all stock, and what has no price.
     *
     * @param  array<string, array{value_cents: int, unknown: int}>  $values  from values()
     * @return array{value_cents: int, unknown_quantity: string, unknown_articles: int}
     */
    public static function total(array $values): array
    {
        $unknown = array_filter(array_column($values, 'unknown'));

        return ['value_cents' => array_sum(array_column($values, 'value_cents')), 'unknown_quantity' => Quantity::format(array_sum($unknown)), 'unknown_articles' => count($unknown)];
    }

    private function quantityQuery(CarbonImmutable $until): Builder
    {
        return DB::table('stock_levels as levels')->where('levels.tenant_id', $this->tenancy->id())->select('levels.article_id')
            ->selectRaw('levels.on_hand - coalesce((select sum(m.quantity) from stock_movements m where m.tenant_id = levels.tenant_id and m.article_id = levels.article_id and m.created_at >= ?), 0) as on_hand', [$until->toIso8601String()]);
    }

    /** @return literal-string */
    private static function sums(): string
    {
        return 'coalesce(sum(remaining * unit_cost_cents + coalesce(freight_cents, 0) * remaining / quantity) filter (where unit_cost_cents is not null), 0) as value, coalesce(sum(remaining) filter (where unit_cost_cents is null), 0) as unknown';
    }

    /**
     * @return array<string, string>
     */
    private function bindings(CarbonImmutable $until): array
    {
        $at = $until->toIso8601String();

        return ['until1' => $at, 'until2' => $at, 'until3' => $at, 'tenant' => $this->tenancy->id()];
    }
}
