<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticlePackaging;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Category;
use App\Domains\Articles\Composition\CompositionInput;
use App\Domains\Articles\Composition\Compositions;
use App\Domains\Articles\Ean;
use App\Domains\Articles\InstallationTimes;
use App\Domains\Articles\PriceRounding;
use App\Domains\Articles\Unit;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The editable fields of an article, shared by creating and changing one: rules, the checks against the database
 * and the clean values.
 */
final class ArticleFields
{
    private const int MAX_CENTS = 100_000_000_00;

    /** Only changed with the right `artikelen.prijzen` (ADR 0168). */
    private const array PRICE_FIELDS = ['cost_price_cents', 'transport_cost_cents', 'sale_price_cents', 'business_price_cents', 'price_mode', 'price_factor', 'no_customer_discount', 'composition_fixed_cents'];

    /** Longest option value of an article group: as long as an article name, so a whole name fits as a value (TAK-0142). */
    public const VALUE_MAX = 200;

    /** Longest article name (the column is varchar(200)). */
    public const NAME_MAX = 200;

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        $cents = ['nullable', 'integer', 'min:0', 'max:'.self::MAX_CENTS];

        return [
            'name' => ['required', 'string', 'max:200'],
            'unit' => ['required', 'string', 'max:20'],
            'ean' => ['nullable', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:20000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'category_id' => ['nullable', 'uuid'],
            'options' => ['nullable', 'array', 'max:5'],
            'options.*' => ['array:name,values'],
            'options.*.name' => ['required', 'string', 'max:40'],
            'options.*.values' => ['required', 'array', 'min:1', 'max:60'],
            'options.*.values.*' => ['required', 'string', 'max:'.self::VALUE_MAX],
            'vat_rate' => ['required', 'integer', Rule::in(Article::VAT_RATES)],
            'revenue_group' => ['nullable', 'string', 'max:40'],
            'cost_price_cents' => $cents,
            'transport_cost_cents' => $cents,
            'sale_price_cents' => $cents,
            'business_price_cents' => $cents,
            'price_mode' => ['required', 'string', Rule::in([Article::PRICE_FIXED, Article::PRICE_FACTOR, Article::PRICE_PARTS])],
            'price_factor' => ['nullable', 'numeric', 'min:'.PriceRounding::MIN_FACTOR, 'max:'.PriceRounding::MAX_FACTOR, 'decimal:0,4'],
            'weight_grams' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'unit_content' => ['nullable', 'numeric', 'gt:0', 'max:1000000', 'decimal:0,4'],
            'stock_managed' => ['nullable', 'boolean'],
            'supplier_delivers' => ['nullable', 'boolean'],
            'phase_out' => ['nullable', 'boolean'],
            'no_customer_discount' => ['nullable', 'boolean'],
            'install_minutes_hundredths' => ['nullable', 'integer', 'min:0', 'max:'.InstallationTimes::MAX],
            'stock_display' => ['nullable', 'string', Rule::in(Article::STOCK_DISPLAYS)],
            'stock_display_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'stock_display_days_min' => ['nullable', 'integer', 'min:1', 'max:365', 'lte:stock_display_days'],
            'specifications' => ['nullable', 'array', 'max:50'],
            'specifications.*' => ['array:name,value'],
            'specifications.*.name' => ['required', 'string', 'max:60'],
            'specifications.*.value' => ['required', 'string', 'max:200'],
            ...CompositionInput::rules(),
        ];
    }

    /**
     * True when the user may set prices (right `artikelen.prijzen`, which brings the right for cost prices). Without a
     * user (the import, behind its own right) it is allowed.
     */
    public static function mayPrice(FormRequest $request): bool
    {
        $user = $request->user();

        return ! $user instanceof User || $user->hasRight('artikelen.prijzen');
    }

    /**
     * Checks that need the database: unit, category (required: a second or third level one, so the main category follows), EAN, options and the price mode.
     */
    public static function check(FormRequest $request, Validator $validator, bool $isGroup, ?string $articleId): void
    {
        $unit = $request->string('unit')->trim()->toString();
        if (! Unit::query()->whereRaw('lower(name) = ?', [Str::lower($unit)])->exists()) {
            $validator->errors()->add('unit', ArticleText::get('unit_unknown'));
        }

        $categoryId = $request->string('category_id')->toString();
        if ($categoryId === '' && ! self::mayLackCategory($articleId)) {
            $validator->errors()->add('category_id', ArticleText::get('category_required'));
        }
        if ($categoryId !== '') {
            $category = Category::query()->select(['id', 'level', 'archived_at', 'parent_id'])->find($categoryId);
            if ($category === null || $category->level < Category::MIN_ARTICLE_LEVEL || $category->archived_at !== null) {
                $validator->errors()->add('category_id', ArticleText::get('category_invalid'));
            }
        }

        if ($request->string('stock_display')->toString() === 'nalevering' && ! $request->filled('stock_display_days')) {
            $validator->errors()->add('stock_display_days', ArticleText::get('stock_display_days'));
        }

        $ean = $request->string('ean')->trim()->toString();
        if ($ean !== '') {
            $clean = Ean::clean($ean);
            if ($clean === null) {
                $validator->errors()->add('ean', ArticleText::get('ean_invalid'));
            } elseif (self::eanTaken($clean, $articleId)) {
                $validator->errors()->add('ean', ArticleText::get('ean_taken'));
            }
        }

        if (self::options($request) === null) {
            $validator->errors()->add('options', ArticleText::get('options_invalid'));
        } elseif (! $isGroup && self::options($request) !== []) {
            $validator->errors()->add('options', ArticleText::get('group_only'));
        }

        // The parts decide what the article costs, so they need the same right as a price (Melding: TAK-0373).
        $composed = self::mayPrice($request) && CompositionInput::composed($request, $articleId);
        if ($composed) {
            $problem = app(Compositions::class)->problem($articleId, $isGroup, CompositionInput::parts($request) ?? []);
            if ($problem !== null) {
                $validator->errors()->add('components', $problem);
            }
        } elseif (self::mayPrice($request) && ! $isGroup && ! $request->exists('components') && $request->string('price_mode')->toString() === Article::PRICE_PARTS) {
            $validator->errors()->add('price_mode', ArticleText::get('composition_needed'));
        }

        // Without a stock figure nobody knows when it is gone, and a composed product has none of its own (ADR 0187).
        $phaseOut = ! $isGroup && ($request->exists('phase_out') ? $request->boolean('phase_out') : $articleId !== null && Article::query()->whereKey($articleId)->where('phase_out', true)->exists());
        if ($phaseOut) {
            $problem = match (true) {
                $request->has('stock_managed') && ! $request->boolean('stock_managed') => 'phase_out_needs_stock',
                $composed || ($articleId !== null && ! $request->exists('components') && app(Compositions::class)->partsOf([$articleId]) !== []) => 'phase_out_composed',
                default => null,
            };
            if ($problem !== null) {
                $validator->errors()->add('phase_out', ArticleText::get($problem));
            }
        }

        if (self::mayPrice($request) && $request->string('price_mode')->toString() === Article::PRICE_FACTOR && ! $isGroup && ! $composed && ! $request->filled('cost_price_cents')) {
            $validator->errors()->add('cost_price_cents', ArticleText::get('factor_needs_cost'));
        }
    }

    /**
     * A sub-article takes the category of its group, and an older article that never had one stays saveable until it is
     * categorised (the counter on the article overview lists them); a new article or one that has a category must keep it.
     */
    private static function mayLackCategory(?string $articleId): bool
    {
        if ($articleId === null) {
            return false;
        }
        $article = Article::query()->select(['id', 'group_id', 'category_id'])->find($articleId);

        return $article !== null && ($article->group_id !== null || $article->category_id === null);
    }

    /** True when another article or any packaging already has this EAN. */
    public static function eanTaken(string $ean, ?string $articleId, ?string $ownArticleForPackagings = null): bool
    {
        $article = Article::query()->whereIn('ean', Ean::forms($ean));
        if ($articleId !== null) {
            $article->whereKeyNot($articleId);
        }
        if ($article->exists()) {
            return true;
        }
        $packaging = ArticlePackaging::query()->whereIn('ean', Ean::forms($ean));
        if ($ownArticleForPackagings !== null) {
            $packaging->where('article_id', '!=', $ownArticleForPackagings);
        }

        return $packaging->exists();
    }

    /**
     * The options of an article group: trimmed, without duplicates. Null when a name or value is double or empty.
     *
     * @return list<array{name: string, values: list<string>}>|null
     */
    public static function options(FormRequest $request): ?array
    {
        $options = [];
        $names = [];
        foreach (array_values($request->array('options')) as $option) {
            if (! is_array($option) || ! is_string($option['name'] ?? null) || ! is_array($option['values'] ?? null)) {
                return null;
            }
            $name = trim($option['name']);
            $values = [];
            foreach ($option['values'] as $value) {
                $value = is_string($value) ? trim($value) : '';
                if ($value === '' || in_array(Str::lower($value), array_map(Str::lower(...), $values), true)) {
                    return null;
                }
                $values[] = $value;
            }
            if ($name === '' || in_array(Str::lower($name), $names, true)) {
                return null;
            }
            $names[] = Str::lower($name);
            $options[] = ['name' => $name, 'values' => $values];
        }

        return $options;
    }

    /**
     * The clean values of the editable fields.
     *
     * @return array<string, mixed>
     */
    public static function values(FormRequest $request, bool $isGroup, ?string $articleId = null): array
    {
        $optional = static fn (string $field): ?int => $request->filled($field) ? $request->integer($field) : null;
        $decimal = static fn (string $field): ?string => $request->filled($field) ? number_format((float) $request->string($field)->toString(), 4, '.', '') : null;
        $specifications = [];
        foreach (array_values($request->array('specifications')) as $row) {
            if (is_array($row) && is_string($row['name'] ?? null) && is_string($row['value'] ?? null)) {
                $specifications[] = ['name' => trim($row['name']), 'value' => trim($row['value'])];
            }
        }
        $ean = $request->string('ean')->trim()->toString();
        $unitName = $request->string('unit')->trim()->toString();
        $unit = Unit::query()->whereRaw('lower(name) = ?', [Str::lower($unitName)])->value('name');
        $revenueGroup = $request->string('revenue_group')->trim()->toString();

        $values = [
            'name' => $request->string('name')->trim()->toString(),
            'unit' => is_string($unit) ? $unit : $unitName,
            'ean' => $ean === '' ? null : Ean::clean($ean),
            'description' => $request->string('description')->trim()->toString(),
            'notes' => $request->string('notes')->trim()->toString(),
            'category_id' => $request->filled('category_id') ? $request->string('category_id')->toString() : null,
            'vat_rate' => $request->integer('vat_rate'),
            'revenue_group' => $revenueGroup === '' ? 'producten' : $revenueGroup,
            'cost_price_cents' => $optional('cost_price_cents'),
            'sale_price_cents' => $optional('sale_price_cents'),
            'business_price_cents' => $optional('business_price_cents'),
            'price_mode' => $request->string('price_mode')->toString(),
            'price_factor' => $decimal('price_factor'),
            'weight_grams' => $optional('weight_grams'),
            'unit_content' => $decimal('unit_content'),
            'stock_managed' => $request->has('stock_managed') ? $request->boolean('stock_managed') : true,
        ];
        // The article form has no field for these, so only when the caller sends them: a page that was left open must not put
        // back old ones (Melding: TAK-0525). A new article starts with what is sent, or empty.
        if ($articleId === null || $request->exists('options')) {
            $values['options'] = $isGroup ? (self::options($request) ?? []) : [];
        }
        if ($articleId === null || $request->exists('specifications')) {
            $values['specifications'] = $specifications;
        }
        // How the stock shows in the shop (Melding: TAK-0011): only changed when the caller sends the field.
        if ($request->exists('stock_display')) {
            $display = $request->string('stock_display')->toString();
            $values['stock_display'] = $display === '' ? 'auto' : $display;
            $values['stock_display_days'] = $display === 'nalevering' ? $request->integer('stock_display_days') : null;
            $values['stock_display_days_min'] = $display === 'nalevering' ? self::lowerBound($request) : null;
        }
        // Internal transport cost per unit (Melding: TAK-0007): only changed when the caller sends the field.
        if ($request->exists('transport_cost_cents')) {
            $values['transport_cost_cents'] = $isGroup ? null : $optional('transport_cost_cents');
        }
        // "Geen klantkorting" (Prijsafspraken, ADR 0150): only changed when the caller sends the field.
        if ($request->exists('no_customer_discount')) {
            $values['no_customer_discount'] = $request->boolean('no_customer_discount');
        }
        // Installation time per unit (Melding: TAK-0362): only changed when the caller sends the field; empty = from the category.
        if ($request->exists('install_minutes_hundredths')) {
            $values['install_minutes_hundredths'] = $optional('install_minutes_hundredths');
        }
        // Delivered by the supplier to the customer (Melding: TAK-0022): only changed when the caller sends the field.
        if ($request->exists('supplier_delivers')) {
            $values['supplier_delivers'] = ! $isGroup && $request->boolean('supplier_delivers');
        }
        // "Uitlopend" (Melding: TAK-0589): only changed when the caller sends the field; the sub-articles carry it, not their group.
        if ($request->exists('phase_out')) {
            $values['phase_out'] = ! $isGroup && $request->boolean('phase_out');
        }
        // Without the right to change prices they keep their value (and a new article starts without): the screen of
        // such a user does not know the cost price, so what it sends must never overwrite it.
        if (! self::mayPrice($request)) {
            return array_diff_key($values, array_flip(self::PRICE_FIELDS));
        }

        return CompositionInput::apply($request, $values, CompositionInput::composed($request, $articleId));
    }

    /**
     * The lower bound of the lead time at "In nalevering" (Melding: TAK-0633): null for one number, also from an older page
     * that does not send it.
     */
    public static function lowerBound(FormRequest $request): ?int
    {
        $min = $request->integer('stock_display_days_min');

        return $min > 0 && $min < $request->integer('stock_display_days') ? $min : null;
    }
}
