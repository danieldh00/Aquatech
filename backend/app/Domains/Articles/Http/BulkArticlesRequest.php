<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Category;
use App\Domains\Articles\Unit;
use App\Domains\Webshop\Promo;
use App\Domains\Webshop\ShippingClasses\ShippingClass;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A bulk action on a selection of articles from the list (Melding: TAK-0009, TAK-0014, TAK-0080): archive, bring back or set
 * category, unit, whether stock is kept and the shipping class (`shipping_class_clear` = follows group or category, `shipping_class_auto` = automatic from
 * weight and measures, TAK-0153). No prices: those need their own preview and are not part of this action.
 */
final class BulkArticlesRequest extends FormRequest
{
    public const string ARCHIVE = 'archive';

    public const string RESTORE = 'restore';

    public const string SET = 'set';

    public const int MAX = 500;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in([self::ARCHIVE, self::RESTORE, self::SET])],
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX],
            'ids.*' => ['required', 'uuid', 'distinct'],
            'category_id' => ['nullable', 'uuid'],
            'unit' => ['nullable', 'string', 'max:20'],
            'stock_managed' => ['nullable', 'boolean'],
            'stock_display' => ['nullable', 'string', Rule::in(Article::STOCK_DISPLAYS)],
            'stock_display_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'stock_display_days_min' => ['nullable', 'integer', 'min:1', 'max:365', 'lte:stock_display_days'],
            'supplier_delivers' => ['nullable', 'boolean'],
            'phase_out' => ['nullable', 'boolean'],
            'brand' => ['nullable', 'string', 'max:60'],
            'brand_clear' => ['nullable', 'boolean'],
            'promo' => ['nullable', 'array:percent,from,until'],
            'promo.percent' => ['required_with:promo', 'numeric', 'not_in:0', 'min:-99.99', 'max:500'],
            'promo.from' => ['nullable', 'date_format:Y-m-d'],
            'promo.until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:promo.from'],
            'promo_clear' => ['nullable', 'boolean'],
            'shipping_class_id' => ['nullable', 'uuid'],
            'shipping_class_clear' => ['nullable', 'boolean'],
            'shipping_class_auto' => ['nullable', 'boolean'],
            'preview' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || $this->action() !== self::SET) {
                    return;
                }
                if ($this->changes() === [] && $this->termsChanges() === []) {
                    $validator->errors()->add('action', ArticleText::get('bulk_nothing_to_set'));

                    return;
                }
                if ($this->string('stock_display')->toString() === 'nalevering' && ! $this->filled('stock_display_days')) {
                    $validator->errors()->add('stock_display_days', ArticleText::get('stock_display_days'));
                }
                if ($this->filled('shipping_class_id') && ! ShippingClass::query()->whereKey($this->string('shipping_class_id')->toString())->exists()) {
                    $validator->errors()->add('shipping_class_id', ArticleText::get('bulk_shipping_class_unknown'));
                }
                if ($this->filled('unit') && ! Unit::query()->whereRaw('lower(name) = ?', [Str::lower($this->string('unit')->trim()->toString())])->exists()) {
                    $validator->errors()->add('unit', ArticleText::get('unit_unknown'));
                }
                if ($this->has('category_id') && ! $this->filled('category_id')) {
                    $validator->errors()->add('category_id', ArticleText::get('category_required'));
                } elseif ($this->filled('category_id')) {
                    $category = Category::query()->select(['id', 'level', 'archived_at'])->find($this->string('category_id')->toString());
                    if ($category === null || $category->level < Category::MIN_ARTICLE_LEVEL || $category->archived_at !== null) {
                        $validator->errors()->add('category_id', ArticleText::get('category_invalid'));
                    }
                }
            },
        ];
    }

    public function action(): string
    {
        return $this->string('action')->toString();
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        $ids = $this->input('ids');

        return is_array($ids) ? array_values(array_filter($ids, is_string(...))) : [];
    }

    /** Whether the call only shows what would change (nothing is written). */
    public function isPreview(): bool
    {
        return $this->boolean('preview');
    }

    /**
     * The webshop terms to set (action `set`): the brand (`brand_clear` removes it) and the temporary price change in basis
     * points, or `promo` = null to remove it (both only with the right for prices). An absent key stays as it is.
     *
     * @return array{brand?: string|null, promo?: array{kind: string, value: int, from: string|null, until: string|null}|null}
     */
    public function termsChanges(): array
    {
        $terms = [];
        if ($this->boolean('brand_clear')) {
            $terms['brand'] = null;
        } elseif ($this->filled('brand')) {
            $terms['brand'] = $this->string('brand')->trim()->toString();
        }
        if (! ArticleFields::mayPrice($this)) {
            return $terms;
        }
        if ($this->boolean('promo_clear')) {
            $terms['promo'] = null;
        } elseif (is_array($this->input('promo'))) {
            $from = $this->input('promo.from');
            $until = $this->input('promo.until');
            $terms['promo'] = [
                'kind' => Promo::KIND_PCT,
                'value' => (int) round($this->float('promo.percent') * 100),
                'from' => is_string($from) && $from !== '' ? $from : null,
                'until' => is_string($until) && $until !== '' ? $until : null,
            ];
        }

        return $terms;
    }

    /**
     * The article columns to set (action `set`). An absent field stays as it is; a category cannot be cleared (checked above).
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        $changes = [];
        if ($this->has('category_id')) {
            $changes['category_id'] = $this->filled('category_id') ? $this->string('category_id')->toString() : null;
        }
        if ($this->filled('unit')) {
            $unitName = $this->string('unit')->trim()->toString();
            $changes['unit'] = Unit::query()->whereRaw('lower(name) = ?', [Str::lower($unitName)])->value('name') ?? $unitName;
        }
        if ($this->has('stock_managed') && $this->input('stock_managed') !== null) {
            $changes['stock_managed'] = $this->boolean('stock_managed');
        }
        if ($this->filled('stock_display')) {
            $display = $this->string('stock_display')->toString();
            $changes['stock_display'] = $display;
            $changes['stock_display_days'] = $display === 'nalevering' ? $this->integer('stock_display_days') : null;
            $changes['stock_display_days_min'] = $display === 'nalevering' ? ArticleFields::lowerBound($this) : null;
        }
        if ($this->has('supplier_delivers') && $this->input('supplier_delivers') !== null) {
            $changes['supplier_delivers'] = $this->boolean('supplier_delivers');
        }
        if ($this->has('phase_out') && $this->input('phase_out') !== null) {
            $changes['phase_out'] = $this->boolean('phase_out');
        }

        if ($this->boolean('shipping_class_auto')) {
            $changes['shipping_class_id'] = null;
            $changes['shipping_class_auto'] = true;
        } elseif ($this->boolean('shipping_class_clear')) {
            $changes['shipping_class_id'] = null;
            $changes['shipping_class_auto'] = false;
        } elseif ($this->filled('shipping_class_id')) {
            $changes['shipping_class_id'] = $this->string('shipping_class_id')->toString();
        }

        return $changes;
    }
}
