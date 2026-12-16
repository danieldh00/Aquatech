<?php

namespace App\Domains\Mcp;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Mcp\Tools\ToolInput;
use App\Domains\Webshop\StockAvailability;
use Illuminate\Support\Facades\Cache;

/**
 * The sellable articles as the AI sees them: standalone articles and article groups with their sub-items, with sale
 * price excl. VAT, VAT rate and free stock. Read through ArticleDirectory (ADR 0023) and remembered for 30 seconds,
 * because the AI often searches a few times in a row. Search is a port of searchArticles in
 * hub/backend/src/mcp/mcp-tool-helpers.js.
 *
 * @phpstan-type SubItem array{code: string, name: string, values: array<string, string>, unit: string, price_cents: int, vat_rate: int, available: int|null, aliases: list<string>}
 * @phpstan-type CatalogueArticle array{code: string, name: string, unit: string, price_cents: int|null, vat_rate: int|null, available: int|null, aliases: list<string>, sub_items: list<SubItem>}
 */
final class ArticleCatalogue
{
    private const int CACHE_SECONDS = 30;

    public function __construct(private readonly ArticleDirectory $articles, private readonly StockAvailability $stock) {}

    /**
     * @return list<CatalogueArticle>
     */
    public function all(): array
    {
        /** @var list<CatalogueArticle> $list */
        $list = Cache::remember('mcp:artikelen', self::CACHE_SECONDS, fn (): array => $this->build());

        return $list;
    }

    /**
     * Articles that have no sale price: not orderable, so not in the catalogue, but they belong in the stock list report.
     *
     * @return list<array{code: string, name: string, unit: string, vat_rate: int, available: int|null}>
     */
    public function unpriced(): array
    {
        $rows = $this->articles->unpriced();
        $stock = $this->stock->available(array_map(static fn (array $row): string => $row['id'], $rows));
        $list = [];
        foreach ($rows as $row) {
            $list[] = ['code' => $row['code'], 'name' => $row['name'], 'unit' => $row['unit'], 'vat_rate' => $row['vat_rate'], 'available' => $row['stock_managed'] ? ($stock[$row['id']] ?? null) : null];
        }

        return $list;
    }

    /**
     * Articles with every search word in code, name, old numbers or a sub-item; when none has all words, the ones with
     * the most words.
     *
     * @return array{items: list<CatalogueArticle>, all_words: bool}
     */
    public function search(string $query, int $limit): array
    {
        $words = array_slice(preg_split('/[^a-z0-9.,\/-]+/', ToolInput::fold($query), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 8);
        if ($words === []) {
            return ['items' => [], 'all_words' => true];
        }
        $scored = [];
        foreach ($this->all() as $article) {
            $parts = [$article['code'], $article['name'], ...$article['aliases']];
            foreach ($article['sub_items'] as $subItem) {
                $parts[] = $subItem['code'].' '.$subItem['name'].' '.implode(' ', $subItem['values']).' '.implode(' ', $subItem['aliases']);
            }
            $haystack = ToolInput::fold(implode(' ', $parts));
            $code = ToolInput::fold($article['code']);
            $hits = count(array_filter($words, static fn (string $word): bool => str_contains($haystack, $word)));
            if ($hits === 0) {
                continue;
            }
            $score = $hits * 10;
            if (count($words) === 1 && $code === $words[0]) {
                $score += 100;
            } elseif (array_filter($words, static fn (string $word): bool => str_starts_with($code, $word)) !== []) {
                $score += 20;
            }
            $scored[] = ['article' => $article, 'hits' => $hits, 'score' => $score];
        }
        $complete = array_values(array_filter($scored, static fn (array $entry): bool => $entry['hits'] === count($words)));
        $chosen = $complete !== [] ? $complete : $scored;
        usort($chosen, static fn (array $left, array $right): int => [$right['score'], $left['article']['code']] <=> [$left['score'], $right['article']['code']]);

        return ['items' => array_map(static fn (array $entry): array => $entry['article'], array_slice($chosen, 0, $limit)), 'all_words' => $complete !== []];
    }

    /**
     * An article code, also of a sub-item, without regard to case. `parent` is the article group of a sub-item.
     *
     * @return array{article: CatalogueArticle|SubItem, parent: CatalogueArticle|null, is_group: bool}|null
     */
    public function find(string $code): ?array
    {
        $wanted = ToolInput::fold($code);
        if ($wanted === '') {
            return null;
        }
        foreach ($this->all() as $article) {
            if (ToolInput::fold($article['code']) === $wanted) {
                return ['article' => $article, 'parent' => null, 'is_group' => $article['sub_items'] !== []];
            }
            foreach ($article['sub_items'] as $subItem) {
                if (ToolInput::fold($subItem['code']) === $wanted) {
                    return ['article' => $subItem, 'parent' => $article, 'is_group' => false];
                }
            }
        }

        return null;
    }

    /**
     * @return list<CatalogueArticle>
     */
    private function build(): array
    {
        $rows = $this->articles->orderable();
        $ids = array_map(static fn (array $row): string => $row['id'], $rows);
        $groupIds = array_values(array_unique(array_filter(array_map(static fn (array $row): ?string => $row['group_id'], $rows), is_string(...))));
        $aliases = $this->articles->aliases([...$ids, ...$groupIds]);
        $stock = $this->stock->available($ids);
        $groups = $this->articles->groups($groupIds);

        $list = [];
        $groupIndex = [];
        $subItems = [];
        foreach ($rows as $row) {
            $available = $row['stock_managed'] ? ($stock[$row['id']] ?? null) : null;
            $group = $row['group_id'] === null ? null : ($groups[$row['group_id']] ?? null);
            if ($group === null) {
                $list[] = [
                    'code' => $row['code'], 'name' => $row['name'], 'unit' => $row['unit'], 'price_cents' => $row['sale_price_cents'],
                    'vat_rate' => $row['vat_rate'], 'available' => $available, 'aliases' => $aliases[$row['id']] ?? [], 'sub_items' => [],
                ];

                continue;
            }
            if (! isset($groupIndex[$group['id']])) {
                $groupIndex[$group['id']] = count($list);
                $list[] = [
                    'code' => $group['code'], 'name' => $group['name'], 'unit' => $group['unit'], 'price_cents' => null,
                    'vat_rate' => $row['vat_rate'], 'available' => null, 'aliases' => $aliases[$group['id']] ?? [], 'sub_items' => [],
                ];
            }
            $subItems[$groupIndex[$group['id']]][] = [
                'code' => $row['code'], 'name' => $row['name'], 'values' => $row['sub_values'], 'unit' => $row['unit'],
                'price_cents' => $row['sale_price_cents'], 'vat_rate' => $row['vat_rate'], 'available' => $available, 'aliases' => $aliases[$row['id']] ?? [],
            ];
        }
        foreach ($subItems as $index => $items) {
            $list[$index] = [...$list[$index], 'sub_items' => $items];
        }

        return $list;
    }

    /**
     * An article as the AI gets to see it (same fields as the old application).
     *
     * @param  CatalogueArticle  $article
     * @return array<string, mixed>
     */
    public static function view(array $article): array
    {
        $view = [
            'code' => $article['code'], 'naam' => $article['name'], 'eenheid' => $article['unit'] !== '' ? $article['unit'] : 'st',
            'prijsExclBtw' => ToolInput::euros($article['price_cents']), 'btw' => $article['vat_rate'], 'beschikbaar' => $article['available'],
        ];
        if ($article['sub_items'] !== []) {
            $view['subartikelen'] = array_map(static fn (array $subItem): array => [
                'code' => $subItem['code'], 'naam' => $subItem['name'], 'kenmerken' => (object) $subItem['values'],
                'prijsExclBtw' => ToolInput::euros($subItem['price_cents']), 'beschikbaar' => $subItem['available'],
            ], array_slice($article['sub_items'], 0, 30));
            $view['let_op'] = 'Gebruik de code van een subartikel (maat/kleur); de code van de artikelgroep heeft geen eigen prijs of voorraad.';
        }

        return $view;
    }
}
