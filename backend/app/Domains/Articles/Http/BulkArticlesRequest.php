<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Category;
use App\Domains\Articles\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A bulk action on a selection of articles from the list (Melding: TAK-0009, TAK-0014): archive, bring back or set
 * category, unit and whether stock is kept. No prices: those need their own preview and are not part of this action.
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
                if ($this->changes() === []) {
                    $validator->errors()->add('action', ArticleText::get('bulk_nothing_to_set'));

                    return;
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

    /**
     * The columns to set (action `set`). An absent field stays as it is; a category cannot be cleared (checked above).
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

        return $changes;
    }
}
