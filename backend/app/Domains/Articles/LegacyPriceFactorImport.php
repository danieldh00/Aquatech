<?php

namespace App\Domains\Articles;

use App\Domains\Audit\AuditLog;
use App\Domains\Suppliers\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Takes the old setting `priceFactors` over into the price settings of this app (ADR 0110): default factor and
 * rounding, the factor per supplier (suppliers kept their id at the article import) and the factor per category.
 * An old category was a node of the webshop menu, identified by a slug; it is matched to an article category of this
 * app on its name (or on the slug of that name). An unknown supplier or category is skipped and reported.
 *
 * Only fills what is still empty: a factor that was set in this app stays. Afterwards the sale prices that follow a
 * factor are put right, like after saving the price settings.
 */
final class LegacyPriceFactorImport
{
    public function __construct(private readonly PriceFactors $prices) {}

    /**
     * @param  mixed  $old  the old value of `priceFactors`
     * @param  array<string, string>  $slugNames  slug => name of the nodes of the old webshop menu (may be empty)
     * @return array<string, int> counts for the report
     */
    public function run(mixed $old, array $slugNames, bool $dryRun = false): array
    {
        $counts = ['default' => 0, 'rounding' => 0, 'suppliers' => 0, 'suppliers_skipped' => 0, 'categories' => 0, 'categories_skipped' => 0, 'already_set' => 0, 'repriced' => 0];
        if (! is_array($old)) {
            return $counts;
        }

        $settings = PriceSettings::current();
        $default = self::factor($old['defaultFactor'] ?? null);
        $rounding = is_array($old['rounding'] ?? null) ? $old['rounding'] : [];
        $mode = is_string($rounding['mode'] ?? null) && isset(PriceRounding::MODES[$rounding['mode']]) ? $rounding['mode'] : null;
        $direction = is_string($rounding['direction'] ?? null) && isset(PriceRounding::DIRECTIONS[$rounding['direction']]) ? $rounding['direction'] : null;

        if ($settings->default_factor !== null) {
            $counts['already_set']++;
        } elseif ($default !== null) {
            $settings->default_factor = $default;
            $counts['default']++;
        }
        $roundingUntouched = $settings->rounding_mode === PriceRounding::DEFAULT_MODE && $settings->rounding_direction === PriceRounding::DEFAULT_DIRECTION;
        if ($roundingUntouched && ($mode !== null || $direction !== null)) {
            $settings->rounding_mode = $mode ?? $settings->rounding_mode;
            $settings->rounding_direction = $direction ?? $settings->rounding_direction;
            $counts['rounding']++;
        }

        $suppliers = [];
        foreach (self::rules($old['suppliers'] ?? null, 'supplierId') as $id => $factor) {
            $supplier = Supplier::query()->select(['id', 'price_factor'])->whereKey($id)->first();
            if ($supplier === null) {
                $counts['suppliers_skipped']++;
            } elseif ($supplier->price_factor !== null) {
                $counts['already_set']++;
            } else {
                $suppliers[$supplier->id] = $factor;
            }
        }

        $categories = [];
        $byName = [];
        foreach (Category::query()->select(['id', 'name', 'price_factor'])->get() as $category) {
            $byName[Str::lower($category->name)][] = $category;
            $byName['slug:'.Str::slug($category->name)][] = $category;
        }
        foreach (self::rules($old['categories'] ?? null, 'categorySlug') as $slug => $factor) {
            $found = $byName['slug:'.$slug] ?? (isset($slugNames[$slug]) ? ($byName[Str::lower($slugNames[$slug])] ?? []) : []);
            if (count($found) !== 1) {
                $counts['categories_skipped']++;
            } elseif ($found[0]->price_factor !== null) {
                $counts['already_set']++;
            } else {
                $categories[$found[0]->id] = $factor;
            }
        }

        $counts['suppliers'] = count($suppliers);
        $counts['categories'] = count($categories);
        if ($dryRun) {
            return $counts;
        }

        // All or nothing: a failure halfway must not leave half-filled settings that the next start counts as already set.
        return DB::transaction(function () use ($settings, $suppliers, $categories, $counts): array {
            $settings->save();
            foreach ($suppliers as $id => $factor) {
                Supplier::query()->whereKey($id)->update(['price_factor' => $factor]);
            }
            foreach ($categories as $id => $factor) {
                Category::query()->whereKey($id)->update(['price_factor' => $factor]);
            }
            $counts['repriced'] = $this->prices->reprice(null, 'overname uit de oude app');
            app(AuditLog::class)->record('articles.price_settings_imported', null, $counts);

            return $counts;
        });
    }

    /**
     * Key to factor from an old list of `{key, factor}` rules; invalid rows are dropped.
     *
     * @return array<string, string>
     */
    private static function rules(mixed $list, string $key): array
    {
        $rules = [];
        foreach (is_array($list) ? $list : [] as $row) {
            $factor = is_array($row) ? self::factor($row['factor'] ?? null) : null;
            if ($factor !== null && is_string($row[$key] ?? null) && $row[$key] !== '') {
                $rules[$row[$key]] = $factor;
            }
        }

        return $rules;
    }

    /** A factor within the allowed range as a string with four decimals, or null. */
    private static function factor(mixed $value): ?string
    {
        if (! is_numeric($value) || (float) $value < PriceRounding::MIN_FACTOR || (float) $value > PriceRounding::MAX_FACTOR) {
            return null;
        }

        return number_format((float) $value, 4, '.', '');
    }
}
