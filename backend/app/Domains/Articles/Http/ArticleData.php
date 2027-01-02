<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticlePackaging;
use App\Domains\Articles\InstallationTimes;
use App\Domains\Articles\PriceProposals;
use App\Domains\Articles\PriceRounding;
use App\Domains\Articles\SubItems\SubItemLinks;
use App\Domains\Stock\Quantity;

/**
 * The fields of an article the API returns. Never the whole model.
 */
final class ArticleData
{
    /**
     * Summary for lists.
     *
     * @return array<string, mixed>
     */
    public static function summary(Article $article): array
    {
        // Only list queries load the count (withCount); reading the raw attributes avoids the strict-mode error elsewhere.
        $count = $article->getAttributes()['sub_items_count'] ?? null;

        return [
            'id' => $article->id,
            'code' => $article->code,
            'name' => $article->name,
            'unit' => $article->unit,
            'ean' => $article->ean,
            'category_id' => $article->category_id,
            'sub_group_id' => $article->sub_group_id,
            'is_group' => $article->is_group,
            'group_id' => $article->group_id,
            'sub_items_count' => is_numeric($count) ? (int) $count : 0,
            'cost_price_cents' => $article->cost_price_cents,
            'sale_price_cents' => $article->sale_price_cents,
            'price_mode' => $article->price_mode,
            'archived' => $article->archived_at !== null,
            'phase_out' => $article->phase_out,
            // Only list queries load the count of AI specifications that wait for a check (spec_draft_count).
            'spec_draft_count' => is_numeric($draftCount = $article->getAttributes()['spec_draft_count'] ?? null) ? (int) $draftCount : 0,
        ];
    }

    /**
     * Everything of one article: fields, prices with the factor that applies, old numbers, suppliers, packagings and
     * (for a group) the sub-articles small to large. Load the relations first.
     *
     * @param  array{factor: string|null, source: string|null, price_cents: int|null}  $price
     * @param  array<string, string>  $supplierNames
     * @param  int|null  $onHand  Stock on hand in ten-thousandths of the base unit; null when the article has no stock
     * @param  array{source: string, received_at: string}|null  $freight  source and date of the last delivery with freight
     * @return array<string, mixed>
     */
    public static function detail(Article $article, array $price, array $supplierNames, ?int $onHand = null, ?array $freight = null): array
    {
        $landed = Article::landedCost($article->cost_price_cents, $article->transport_cost_cents);
        $subItems = $article->is_group ? $article->subItems->all() : [];
        $subItems = SubItemLinks::ordered(array_values($subItems));
        $group = $article->group_id !== null ? $article->articleGroup : null;

        return [
            ...self::summary($article),
            'description' => $article->description,
            'notes' => $article->notes,
            'main_group_id' => $article->main_group_id,
            'options' => $article->options,
            'sub_values' => (object) $article->sub_values,
            'vat_rate' => $article->vat_rate,
            'revenue_group' => $article->revenue_group,
            'business_price_cents' => $article->business_price_cents,
            'transport_cost_cents' => $article->transport_cost_cents,
            'price_factor' => $article->price_factor,
            'weight_grams' => $article->weight_grams,
            'unit_content' => $article->unit_content,
            'stock_managed' => $article->stock_managed,
            'phase_out_archived' => $article->phase_out_archived,
            'supplier_delivers' => $article->supplier_delivers,
            'no_customer_discount' => $article->no_customer_discount,
            'install_minutes_hundredths' => $article->install_minutes_hundredths,
            // What applies without an own time: that of the article group or category (Melding: TAK-0362).
            'install_minutes_inherited' => app(InstallationTimes::class)->inherited($article),
            'stock_display' => $article->stock_display,
            'stock_display_days' => $article->stock_display_days,
            // Lower bound of a range such as 5-10; the same as the days for one number (Melding: TAK-0633).
            'stock_display_days_min' => $article->stock_display_days_min ?? $article->stock_display_days,
            'specifications' => $article->specifications,
            'specification_drafts' => $article->specifications_draft,
            'price' => [
                'factor' => $price['factor'],
                'source' => $price['source'],
                'factor_price_cents' => $price['price_cents'],
                // Margin on the Kostprijs (purchase + inbound transport, TAK-0165), in % of the sale price and per unit.
                'margin_pct' => PriceRounding::marginPct($article->sale_price_cents, $landed),
                'margin_cents' => $landed === null || $article->sale_price_cents === null ? null : $article->sale_price_cents - $landed,
                'cost_cents' => $landed,
                'transport_source' => $freight['source'] ?? null,
                'transport_at' => $freight['received_at'] ?? null,
                'proposal' => PriceProposals::of($article, $price['price_cents']),
            ],
            'group' => $group !== null ? ['id' => $group->id, 'code' => $group->code, 'name' => $group->name] : null,
            'aliases' => $article->aliases->map(fn ($alias): array => ['alias' => $alias->alias, 'kind' => $alias->kind, 'created_at' => $alias->created_at?->toIso8601String(), 'by' => $alias->creator?->name])->values()->all(),
            'suppliers' => $article->supplierLinks->map(fn ($link): array => [
                'supplier_id' => $link->supplier_id,
                'supplier_name' => $supplierNames[$link->supplier_id] ?? '',
                'supplier_sku' => $link->supplier_sku,
                'cost_price_cents' => $link->cost_price_cents,
                'order_qty' => $link->order_qty,
                'lead_days' => $link->lead_days,
                'lead_days_min' => $link->lead_days === null ? null : ($link->lead_days_min ?? $link->lead_days),
                'preferred' => $link->preferred,
                'supplier_product_name' => $link->supplier_product_name,
                'supplier_note' => $link->supplier_note,
                'packs' => $link->packs->map(fn ($pack): array => [
                    'name' => $pack->name,
                    'qty' => $pack->qty,
                    'supplier_sku' => $pack->supplier_sku,
                    'cost_price_cents' => $pack->cost_price_cents,
                ])->values()->all(),
            ])->values()->all(),
            'packagings' => $article->packagings->map(fn ($packaging): array => [
                'id' => $packaging->id,
                'code' => $packaging->code,
                'name' => $packaging->name,
                'parent_code' => $packaging->parent_id !== null ? $article->packagings->firstWhere('id', $packaging->parent_id)?->code : null,
                'parent_qty' => $packaging->parent_qty,
                'factor' => $packaging->factor,
                'sale_price_cents' => $packaging->sale_price_cents,
                'business_price_cents' => $packaging->business_price_cents,
                'ean' => $packaging->ean,
                'audience' => $packaging->audience,
                'active' => $packaging->active,
                'location' => $packaging->location,
                ...self::derived($packaging, $article->cost_price_cents, $onHand),
            ])->values()->all(),
            ...self::stockSplit($article, $onHand),
            'sub_items' => array_map(static fn (Article $sub): array => [
                'id' => $sub->id,
                'code' => $sub->code,
                'name' => $sub->name,
                'manufacturer_code' => $sub->manufacturer_code,
                'sub_values' => (object) $sub->sub_values,
                'sale_price_cents' => $sub->sale_price_cents,
                'archived' => $sub->archived_at !== null,
                'phase_out' => $sub->phase_out,
            ], $subItems),
        ];
    }

    /**
     * Display-only figures of a packaging, derived from the base article (Melding: TAK-0010): the stock is the base
     * stock divided by the factor, rounded down, and the cost price is the base cost times the factor. A packaging has
     * no stock or value of its own.
     *
     * @return array{stock: int|null, cost_price_cents: int|null}
     */
    private static function derived(ArticlePackaging $packaging, ?int $costCents, ?int $onHand): array
    {
        return [
            'stock' => $onHand === null ? null : max(0, intdiv($onHand, $packaging->factor * Quantity::SCALE)),
            'cost_price_cents' => $costCents === null ? null : $costCents * $packaging->factor,
        ];
    }

    /**
     * The stock split over the packagings, largest first, e.g. 12 boxes + 4 bags + 3 loose.
     *
     * @return array{stock_split: list<array{code: string, name: string, qty: int}>, stock_loose: int|null}
     */
    private static function stockSplit(Article $article, ?int $onHand): array
    {
        if ($onHand === null) {
            return ['stock_split' => [], 'stock_loose' => null];
        }
        $left = max(0, intdiv($onHand, Quantity::SCALE));
        $packagings = $article->packagings->where('active', true)->sortByDesc('factor')->all();
        $split = [];
        foreach ($packagings as $packaging) {
            if ($packaging->factor <= $left) {
                $split[] = ['code' => $packaging->code, 'name' => $packaging->name, 'qty' => intdiv($left, $packaging->factor)];
                $left %= $packaging->factor;
            }
        }

        return ['stock_split' => $split, 'stock_loose' => $left];
    }
}
