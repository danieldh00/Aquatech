<?php

namespace App\Domains\Articles\Composition;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Stock\Quantity;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Composed products (ADR 0174, Melding: TAK-0373): which articles one is made of, with the checks and the amounts for
 * the article screen. Internal only: nothing here may reach the webshop or a customer document. Quantities are in
 * ten-thousandths of the base unit of the part, amounts in cents excluding VAT.
 *
 * @phpstan-type Part array{article_id: string, quantity: int}
 * @phpstan-type Overview array{lines: list<array{article_id: string, code: string, name: string, unit: string, quantity: string, stock_managed: bool, archived: bool, cost_price_cents: int|null, sale_price_cents: int|null, sale_total_cents: int|null}>, parts_cost_price_cents: int|null, parts_sale_price_cents: int|null, fixed_sale_price_cents: int, total_sale_price_cents: int|null}
 */
final class Compositions
{
    /** Most different articles in one composed product. */
    public const int MAX_PARTS = 50;

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * The parts per composed product; an article that is not composed is left out.
     *
     * @param  list<string>  $articleIds
     * @return array<string, list<Part>>
     */
    public function partsOf(array $articleIds): array
    {
        return $this->read($articleIds, false);
    }

    /**
     * Like partsOf, only the parts that are kept in stock: glue or labour without stock never limits how many pieces can
     * be made and is never booked or reserved.
     *
     * @param  list<string>  $articleIds
     * @return array<string, list<Part>>
     */
    public function stockPartsOf(array $articleIds): array
    {
        return $this->read($articleIds, true);
    }

    /**
     * @param  list<string>  $articleIds
     * @return array<string, list<Part>>
     */
    private function read(array $articleIds, bool $stockOnly): array
    {
        if ($articleIds === []) {
            return [];
        }
        $parts = [];
        $query = ArticleComponent::query()->select(['article_id', 'component_id', 'quantity'])->whereIn('article_id', $articleIds);
        if ($stockOnly) {
            $query->whereIn('component_id', Article::query()->select('id')->where('stock_managed', true));
        }
        foreach ($query->orderBy('sort')->orderBy('id')->get() as $row) {
            $parts[$row->article_id][] = ['article_id' => $row->component_id, 'quantity' => Quantity::parse($row->quantity)];
        }

        return $parts;
    }

    /**
     * One composition is saved at a time per organisation, until the end of the transaction: two users who save A = [B] and
     * B = [A] at the same moment must not both pass the check (Melding: TAK-0446). Archiving and un-archiving articles take
     * it too, so an active composition never keeps an archived part (Melding: TAK-0455). Always take it before the first
     * lock on an existing article, otherwise two sessions can wait for each other. Taking it twice is harmless.
     */
    public function lock(): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['article-compositions:'.$this->tenancy->id()]);
    }

    /**
     * Replaces the parts of an article; an empty list makes it a normal article again. The prices follow in the
     * database. Call inside the transaction that saves the article: the check of the request ran before it, so it is
     * repeated here under the lock.
     *
     * @param  list<Part>  $parts
     *
     * @throws ValidationException
     */
    public function save(Article $article, array $parts): void
    {
        if ($parts !== []) {
            $this->lock();
            $problem = $this->problem($article->id, $article->is_group, $parts);
            if ($problem !== null) {
                throw ValidationException::withMessages(['components' => [$problem]]);
            }
        }
        ArticleComponent::query()->where('article_id', $article->id)->whereNotIn('component_id', array_column($parts, 'article_id'))->delete();
        foreach ($parts as $index => $part) {
            ArticleComponent::query()->updateOrCreate(
                ['article_id' => $article->id, 'component_id' => $part['article_id']],
                ['quantity' => Quantity::forDatabase($part['quantity']), 'sort' => $index + 1],
            );
        }
    }

    /**
     * Why these parts cannot make up the article, or null. A part is one existing, active article: no group, not the
     * article itself and not composed itself; an article that is a part somewhere cannot become composed.
     *
     * @param  list<Part>  $parts
     */
    public function problem(?string $articleId, bool $isGroup, array $parts): ?string
    {
        if ($parts === []) {
            return null;
        }
        if ($isGroup) {
            return ArticleText::get('composition_group');
        }
        $ids = array_column($parts, 'article_id');
        if (count(array_unique($ids)) !== count($ids)) {
            return ArticleText::get('composition_twice');
        }
        if ($articleId !== null && in_array($articleId, $ids, true)) {
            return ArticleText::get('composition_self');
        }
        if ($articleId !== null && ($users = $this->usedIn([$articleId], true)[$articleId] ?? []) !== []) {
            return ArticleText::get('composition_is_part', ['codes' => implode(', ', $users)]);
        }
        $articles = Article::query()->select(['id', 'code', 'is_group', 'archived_at'])->whereIn('id', $ids)->get()->keyBy('id');
        $current = $articleId === null ? [] : array_column($this->partsOf([$articleId])[$articleId] ?? [], 'article_id');
        $composed = $this->partsOf($ids);
        foreach ($ids as $id) {
            $article = $articles->get($id);
            // A part that was archived later may stay, so the article can still be saved.
            $problem = match (true) {
                $article === null => 'composition_unknown',
                $article->is_group => 'composition_part_group',
                isset($composed[$id]) => 'composition_nested',
                $article->archived_at !== null && ! in_array($id, $current, true) => 'composition_part_archived',
                default => null,
            };
            if ($problem !== null) {
                return ArticleText::get($problem, ['code' => $article->code ?? '']);
            }
        }

        return null;
    }

    /**
     * Why these articles cannot come out of the archive together: a composed product needs parts that are active (or come
     * back in the same go) and that are not composed themselves. An article without a problem is left out.
     *
     * @param  list<string>  $articleIds
     * @return array<string, string>
     */
    public function restoreProblems(array $articleIds): array
    {
        $parts = $this->partsOf($articleIds);
        $partIds = array_values(array_unique(array_column(array_merge(...array_values($parts)), 'article_id')));
        if ($partIds === []) {
            return [];
        }
        $composed = $this->partsOf($partIds);
        $articles = Article::query()->select(['id', 'code', 'archived_at'])->whereIn('id', $partIds)->get()->keyBy('id');
        $problems = [];
        foreach ($parts as $articleId => $lines) {
            foreach ($lines as $line) {
                $part = $articles->get($line['article_id']);
                $problem = match (true) {
                    isset($composed[$line['article_id']]) => 'composition_nested',
                    $part?->archived_at !== null && ! in_array($line['article_id'], $articleIds, true) => 'composition_restore_part',
                    default => null,
                };
                if ($problem !== null) {
                    $problems[$articleId] = ArticleText::get($problem, ['code' => $part->code ?? '']);
                    break;
                }
            }
        }

        return $problems;
    }

    /**
     * The codes of the active composed products each article is a part of, or also the archived ones; an article that is
     * no part is left out.
     *
     * @param  list<string>  $articleIds
     * @return array<string, list<string>>
     */
    public function usedIn(array $articleIds, bool $withArchived = false): array
    {
        if ($articleIds === []) {
            return [];
        }
        $rows = ArticleComponent::query()->whereIn('component_id', $articleIds)->get(['article_id', 'component_id']);
        $codes = Article::query()->whereIn('id', $rows->pluck('article_id')->unique())->when(! $withArchived, static fn (Builder $query): Builder => $query->whereNull('archived_at'))->orderBy('code')->pluck('code', 'id');
        $used = [];
        foreach ($rows as $row) {
            $code = $codes->get($row->article_id);
            if (is_string($code)) {
                $used[$row->component_id][] = $code;
            }
        }

        return $used;
    }

    /**
     * The ids of the composed products that have one of these articles as a part.
     *
     * @param  list<string>  $articleIds
     * @return list<string>
     */
    public function composedOf(array $articleIds): array
    {
        return $articleIds === [] ? [] : array_values(array_unique(ArticleComponent::query()->whereIn('component_id', $articleIds)->get(['article_id'])->map(static fn (ArticleComponent $row): string => $row->article_id)->all()));
    }

    /**
     * The block Samenstelling: every part with its prices and the totals. The same rounding as the database (per part to
     * cents); a part without a price makes that total unknown.
     *
     * @param  list<Part>  $parts
     * @return Overview
     */
    public function overview(array $parts, int $fixedCents): array
    {
        $articles = $parts === [] ? collect() : Article::query()
            ->select(['id', 'code', 'name', 'unit', 'stock_managed', 'archived_at', 'cost_price_cents', 'transport_cost_cents', 'sale_price_cents'])
            ->whereIn('id', array_column($parts, 'article_id'))->get()->keyBy('id');
        $lines = [];
        $cost = $parts === [] ? null : 0;
        $sale = $parts === [] ? null : 0;
        foreach ($parts as $part) {
            $article = $articles->get($part['article_id']);
            if (! $article instanceof Article) {
                continue;
            }
            $unitCost = Article::landedCost($article->cost_price_cents, $article->transport_cost_cents);
            $saleTotal = $article->sale_price_cents === null ? null : Quantity::valueCents($part['quantity'], $article->sale_price_cents);
            $cost = $cost === null || $unitCost === null ? null : $cost + Quantity::valueCents($part['quantity'], $unitCost);
            $sale = $sale === null || $saleTotal === null ? null : $sale + $saleTotal;
            $lines[] = [
                'article_id' => $article->id, 'code' => $article->code, 'name' => $article->name, 'unit' => $article->unit,
                'quantity' => Quantity::format($part['quantity']),
                'stock_managed' => $article->stock_managed,
                'archived' => $article->archived_at !== null,
                'cost_price_cents' => $unitCost,
                'sale_price_cents' => $article->sale_price_cents,
                'sale_total_cents' => $saleTotal,
            ];
        }

        return [
            'lines' => $lines,
            'parts_cost_price_cents' => $cost,
            'parts_sale_price_cents' => $sale,
            'fixed_sale_price_cents' => $fixedCents,
            'total_sale_price_cents' => $sale === null ? null : $sale + $fixedCents,
        ];
    }
}
