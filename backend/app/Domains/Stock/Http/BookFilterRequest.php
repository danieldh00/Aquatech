<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Category;
use App\Domains\Suppliers\Supplier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Which articles "Voorraad boeken" lists (Melding: TAK-0322): one or more categories (the ones below them are
 * included), one supplier and/or exactly some articles (from the selection in the article list). An id of another
 * organisation or that does not exist is a validation error, never a leak.
 */
final class BookFilterRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'categories' => ['nullable', 'array', 'max:50'],
            'categories.*' => ['uuid', 'distinct'],
            'supplier' => ['nullable', 'uuid'],
            'articles' => ['nullable', 'array', 'max:3000'],
            'articles.*' => ['uuid', 'distinct'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                if (count($this->categoryIds()) !== Category::query()->whereIn('id', $this->categoryIds())->count()) {
                    $validator->errors()->add('categories', 'Onbekende categorie.');
                }
                $supplier = $this->supplierId();
                if ($supplier !== null && ! Supplier::query()->whereKey($supplier)->exists()) {
                    $validator->errors()->add('supplier', 'Onbekende leverancier.');
                }
                if (count($this->articleIds()) !== Article::query()->whereIn('id', $this->articleIds())->count()) {
                    $validator->errors()->add('articles', 'Onbekend artikel.');
                }
            },
        ];
    }

    /**
     * @return list<string>
     */
    public function categoryIds(): array
    {
        return self::ids($this->input('categories'));
    }

    public function supplierId(): ?string
    {
        $supplier = $this->input('supplier');

        return is_string($supplier) && $supplier !== '' ? $supplier : null;
    }

    /**
     * @return list<string>
     */
    public function articleIds(): array
    {
        return self::ids($this->input('articles'));
    }

    /**
     * @return list<string>
     */
    private static function ids(mixed $input): array
    {
        return array_values(array_filter(is_array($input) ? $input : [], is_string(...)));
    }
}
