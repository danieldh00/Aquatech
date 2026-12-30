<?php

namespace App\Domains\Stock;

use App\Domains\Articles\Article;
use App\Domains\Articles\Composition\Compositions;
use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\WebOrder;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Archives an article that is phased out ("Uitlopend", Melding: TAK-0589, ADR 0187) once nothing is left to sell or to
 * deliver, and brings it back when there is something again. It always looks at how things are now, so it can run after
 * every booking and as often as needed. Only what it archived itself (`phase_out_archived`) comes back by itself.
 */
#[Scoped]
final class PhaseOut
{
    private int $asked = 0;

    private int $handled = 0;

    public function __construct(private readonly Tenancy $tenancy, private readonly Compositions $compositions, private readonly AuditLog $audit) {}

    /**
     * Settles once the running transaction is stored: a thousand bookings in one transaction settle once. A failure never
     * undoes the booking that asked for it; the scheduled run tries again.
     */
    public function later(): void
    {
        $turn = ++$this->asked;
        DB::afterCommit(function () use ($turn): void {
            if ($turn <= $this->handled) {
                return;
            }
            $this->handled = $this->asked;
            try {
                $this->settle();
            } catch (Throwable $error) {
                report($error);
            }
        });
    }

    /**
     * Archives and restores what has to change now.
     *
     * @return array{archived: list<string>, restored: list<string>} the codes
     */
    public function settle(): array
    {
        $done = ['archived' => [], 'restored' => []];
        if (! Article::query()->where(static fn (Builder $any): Builder => $any->where('phase_out', true)->orWhere('phase_out_archived', true))->exists()) {
            return $done;
        }
        if (! $this->toArchive()->exists() && ! $this->toRestore()->exists() && ! $this->groupsToArchive()->exists() && ! $this->groupsToRestore()->exists()) {
            return $done;
        }
        $done = DB::transaction(function (): array {
            // Nobody saves a composition, archives or gives stock to an order meanwhile. The stock and article rows are never
            // waited for: whoever holds one settles again after its own booking, so this can never be part of a deadlock.
            $this->compositions->lock();
            app(OrderStock::class)->lock();
            $now = CarbonImmutable::now();
            $archive = $this->held($this->toArchive());
            Article::query()->whereIn('id', array_keys($archive))->update(['archived_at' => $now, 'phase_out_archived' => true]);
            $restore = $this->held($this->toRestore());
            Article::query()->whereIn('id', array_keys($restore))->update(['archived_at' => null, 'phase_out_archived' => false]);
            $groups = $this->held($this->groupsToArchive());
            Article::query()->whereIn('id', array_keys($groups))->update(['archived_at' => $now, 'phase_out_archived' => true]);
            $back = $this->held($this->groupsToRestore());
            Article::query()->whereIn('id', array_keys($back))->update(['archived_at' => null, 'phase_out_archived' => false]);

            return ['archived' => array_values($archive + $groups), 'restored' => array_values($restore + $back)];
        });
        foreach (['archived' => 'articles.phase_out_archived', 'restored' => 'articles.phase_out_restored'] as $key => $action) {
            if ($done[$key] !== []) {
                $this->audit->record($action, null, ['articles' => implode(', ', array_slice($done[$key], 0, 50)), 'count' => count($done[$key])]);
            }
        }

        return $done;
    }

    /**
     * What changes when somebody takes articles out of the archive: one without stock is a normal article again, otherwise it
     * would be archived again at the next booking.
     *
     * @return array<string, mixed>
     */
    public static function byHand(): array
    {
        return ['archived_at' => null, 'phase_out' => DB::raw('phase_out and exists (select 1 from stock_levels as level where level.article_id = articles.id and level.tenant_id = articles.tenant_id and level.on_hand > 0)'), 'phase_out_archived' => false];
    }

    /**
     * The codes of the found articles whose rows nobody else is changing, locked.
     *
     * @param  Builder<Article>  $query
     * @return array<string, string> by id
     */
    private function held(Builder $query): array
    {
        $ids = (clone $query)->orderBy('id')->pluck('id');
        if ($ids->isEmpty()) {
            return [];
        }
        $mine = StockLevel::query()->select(['id', 'article_id'])->whereIn('article_id', $ids)->orderBy('article_id')->lock('for update skip locked')->get()->pluck('article_id');
        $busy = StockLevel::query()->whereIn('article_id', $ids)->whereNotIn('article_id', $mine)->pluck('article_id');
        $free = Article::query()->select(['id'])->whereIn('id', $ids->diff($busy))->orderBy('id')->lock('for update skip locked')->pluck('id');
        $held = [];
        // Asked again now that the rows are held: a booking may have been stored since the first look.
        foreach ((clone $query)->whereIn('id', $free)->get(['id', 'code']) as $article) {
            $held[$article->id] = $article->code;
        }

        return $held;
    }

    /** @return Builder<Article> */
    private function toArchive(): Builder
    {
        return Article::query()->where('phase_out', true)->where('is_group', false)->whereNull('archived_at')->where($this->finished(...));
    }

    /**
     * What this class archived and is needed again, or is no longer phased out. A sub-article of a group that somebody
     * archived by hand stays with its group.
     *
     * @return Builder<Article>
     */
    private function toRestore(): Builder
    {
        return Article::query()->where('phase_out_archived', true)->where('is_group', false)->whereNotNull('archived_at')
            ->where(fn (Builder $back): Builder => $back->where('phase_out', false)->orWhereNot($this->finished(...)))
            ->whereNotExists(fn (QueryBuilder $group): QueryBuilder => $this->from($group, 'articles', 'parent')->whereColumn('parent.id', 'articles.group_id')
                ->whereNotNull('parent.archived_at')->where('parent.phase_out_archived', false));
    }

    /**
     * A main product goes only when all its sub-articles are in the archive, at least one of them by this class.
     *
     * @return Builder<Article>
     */
    private function groupsToArchive(): Builder
    {
        return Article::query()->where('is_group', true)->whereNull('archived_at')
            ->whereExists(fn (QueryBuilder $sub): QueryBuilder => $this->from($sub, 'articles', 'sub')->whereColumn('sub.group_id', 'articles.id')->where('sub.phase_out_archived', true))
            ->whereNotExists(fn (QueryBuilder $sub): QueryBuilder => $this->from($sub, 'articles', 'sub')->whereColumn('sub.group_id', 'articles.id')->whereNull('sub.archived_at'));
    }

    /** @return Builder<Article> */
    private function groupsToRestore(): Builder
    {
        return Article::query()->where('is_group', true)->where('phase_out_archived', true)->whereNotNull('archived_at')
            ->whereExists(fn (QueryBuilder $sub): QueryBuilder => $this->from($sub, 'articles', 'sub')->whereColumn('sub.group_id', 'articles.id')->whereNull('sub.archived_at'));
    }

    /**
     * Nothing on hand, nothing reserved, no order line still to deliver (also when its reservation has passed) and not a
     * part of a composed product that is active or still has to be delivered.
     *
     * @param  Builder<Article>  $query
     */
    private function finished(Builder $query): void
    {
        $tenant = $this->tenancy->id();
        $self = static fn (string $column): callable => static function (QueryBuilder $wanted) use ($column, $tenant): void {
            $wanted->whereColumn($column, 'articles.id')->orWhereIn($column, static fn (QueryBuilder $made): QueryBuilder => $made->select('used.article_id')->from('article_components as used')->where('used.tenant_id', $tenant)->whereColumn('used.component_id', 'articles.id'));
        };
        $query->where('stock_managed', true)
            ->whereNotExists(fn (QueryBuilder $level): QueryBuilder => $this->from($level, 'stock_levels', 'level')->whereColumn('level.article_id', 'articles.id')->where('level.on_hand', '>', 0))
            ->whereNotExists(fn (QueryBuilder $held): QueryBuilder => $this->from($held, 'stock_reservations', 'held')->where($self('held.article_id')))
            ->whereNotExists(fn (QueryBuilder $line): QueryBuilder => $this->from($line, 'web_order_lines', 'line')->join('web_orders as sold', 'sold.id', '=', 'line.web_order_id')
                ->where('sold.tenant_id', $tenant)->where('sold.status', WebOrder::NEW)->where($self('line.article_id'))
                ->whereRaw('line.qty > coalesce((select sum(sent.qty) from web_order_shipment_lines as sent where sent.web_order_line_id = line.id and sent.tenant_id = line.tenant_id), 0)'))
            ->whereNotExists(fn (QueryBuilder $part): QueryBuilder => $this->from($part, 'article_components', 'part')->join('articles as product', 'product.id', '=', 'part.article_id')
                ->where('product.tenant_id', $tenant)->whereColumn('part.component_id', 'articles.id')->whereNull('product.archived_at'));
    }

    private function from(QueryBuilder $query, string $table, string $alias): QueryBuilder
    {
        return $query->selectRaw('1')->from($table.' as '.$alias)->where($alias.'.tenant_id', $this->tenancy->id());
    }
}
