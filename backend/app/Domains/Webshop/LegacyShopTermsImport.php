<?php

namespace App\Domains\Webshop;

use App\Domains\Articles\ArticleDirectory;
use App\Support\Legacy\LegacySchema;
use Illuminate\Support\Facades\DB;

/**
 * Copies the webshop terms of every old article into `shop_article_terms` (ADR 0045): whether it is in the shop, the
 * temporary price change and the wholesale terms. Without this step the takeover brings the articles but the shop shows
 * nothing, because an article is only in the shop with a published row here.
 *
 * In the shop the old app showed an article that is not archived and has "in webshop" on (`shop_sync`) and a sale price,
 * and every article group (a group only shows with a published sub-item, here as there). Old euros with decimals become
 * cents, old percentages basis points. Safe to run again: an article that already has terms here is left alone.
 */
final class LegacyShopTermsImport
{
    public function __construct(private readonly ArticleDirectory $articles) {}

    /**
     * @return array{published: int, hidden: int, existing: int, promos: int, promos_dropped: int, tiers_dropped: int}
     */
    public function run(LegacySchema $legacy, string $tenantId): array
    {
        $counts = ['published' => 0, 'hidden' => 0, 'existing' => 0, 'promos' => 0, 'promos_dropped' => 0, 'tiers_dropped' => 0];
        $columns = ['id', 'is_group', 'archived', 'sale_price'];
        foreach (['shop_sync', 'order_pack_size', 'order_min_qty', 'price_tiers', 'promo_kind', 'promo_value', 'promo_from', 'promo_until'] as $column) {
            if ($legacy->hasColumn('stock_items', $column)) {
                $columns[] = $column;
            }
        }
        $articles = array_flip($this->articles->ids());
        $present = ShopArticleTerms::query()->pluck('article_id')->flip()->all();

        DB::transaction(function () use ($legacy, $tenantId, $columns, $articles, $present, &$counts): void {
            foreach ($legacy->table('stock_items')->select($columns)->where('tenant_id', $tenantId)->orderBy('id')->cursor() as $row) {
                $id = is_scalar($row->id) ? (string) $row->id : '';
                if (! isset($articles[$id])) {
                    continue;
                }
                if (isset($present[$id])) {
                    $counts['existing']++;

                    continue;
                }
                $published = $this->published($row);
                $promo = $this->promo($row, $counts);
                $terms = new ShopArticleTerms;
                $terms->forceFill([
                    'article_id' => $id, 'published' => $published,
                    'promo_kind' => $promo['kind'], 'promo_value' => $promo['value'], 'promo_from' => $promo['from'], 'promo_until' => $promo['until'],
                    'pack_size' => $this->term($row->order_pack_size ?? null), 'min_qty' => $this->term($row->order_min_qty ?? null),
                    'price_tiers' => $this->tiers($row->price_tiers ?? null, $counts),
                ])->save();
                $counts[$published ? 'published' : 'hidden']++;
            }
        });
        /** @var array{published: int, hidden: int, existing: int, promos: int, promos_dropped: int, tiers_dropped: int} $counts the closure only increments these keys */

        return $counts;
    }

    /** In the old shop: not archived, and a group, or "in webshop" with a sale price. */
    private function published(\stdClass $row): bool
    {
        if ($this->flag($row->archived ?? null)) {
            return false;
        }
        if ($this->flag($row->is_group ?? null)) {
            return true;
        }

        return $this->flag($row->shop_sync ?? null) && is_numeric($row->sale_price ?? null);
    }

    /**
     * The old price change: `pct` in percent (signed) becomes basis points, `amount` in euros excluding VAT becomes cents.
     * Outside the limits of this app it is left out (the regular price applies) and counted.
     *
     * @param  array<string, int>  $counts
     * @return array{kind: string|null, value: int|null, from: string|null, until: string|null}
     */
    private function promo(\stdClass $row, array &$counts): array
    {
        $none = ['kind' => null, 'value' => null, 'from' => null, 'until' => null];
        $kind = $row->promo_kind ?? null;
        if (! in_array($kind, Promo::KINDS, true) || ! is_numeric($row->promo_value ?? null)) {
            return $none;
        }
        $value = (int) round((float) $row->promo_value * 100);
        $valid = $kind === Promo::KIND_PCT
            ? $value !== 0 && $value >= -Promo::MAX_LOWER_BP && $value <= Promo::MAX_RAISE_BP
            : $value !== 0 && abs($value) <= Promo::MAX_AMOUNT_CENTS;
        if (! $valid) {
            $counts['promos_dropped']++;

            return $none;
        }
        $counts['promos']++;

        return ['kind' => $kind, 'value' => $value, 'from' => $this->day($row->promo_from ?? null), 'until' => $this->day($row->promo_until ?? null)];
    }

    /**
     * Old graduated prices `[{minQty, discountPct}]` (JSON text) as `[{min_qty, discount_bp}]`; an invalid list is left
     * out as a whole (no wholesale tiers) and counted.
     *
     * @param  array<string, int>  $counts
     * @return list<array{min_qty: int, discount_bp: int}>
     */
    private function tiers(mixed $json, array &$counts): array
    {
        $list = is_string($json) ? json_decode($json, true) : $json;
        if (! is_array($list) || $list === []) {
            return [];
        }
        $tiers = [];
        foreach ($list as $tier) {
            $min = is_array($tier) ? ($tier['minQty'] ?? null) : null;
            $pct = is_array($tier) ? ($tier['discountPct'] ?? null) : null;
            $bp = is_numeric($pct) ? (int) round((float) $pct * 100) : 0;
            if (! is_int($min) || $min < 2 || $min > WholesaleTerms::MAX_TERM || $bp <= 0 || $bp > WholesaleTerms::MAX_TIER_BP) {
                $counts['tiers_dropped']++;

                return [];
            }
            $tiers[] = ['min_qty' => $min, 'discount_bp' => $bp];
        }
        if (count($tiers) > WholesaleTerms::MAX_TIERS) {
            $counts['tiers_dropped']++;

            return [];
        }
        usort($tiers, fn (array $left, array $right): int => $left['min_qty'] <=> $right['min_qty']);

        return $tiers;
    }

    /** A pack size or minimum order quantity: a whole number from 1 to the limit, else 1. */
    private function term(mixed $value): int
    {
        return is_numeric($value) && (int) $value >= 1 && (int) $value <= WholesaleTerms::MAX_TERM ? (int) $value : 1;
    }

    private function day(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1 ? substr($value, 0, 10) : null;
    }

    private function flag(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 't' || $value === 'true';
    }
}
