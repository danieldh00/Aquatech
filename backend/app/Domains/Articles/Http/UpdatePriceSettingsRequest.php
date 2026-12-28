<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Category;
use App\Domains\Articles\PriceRounding;
use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * New price settings. The lists of categories and suppliers replace the old ones: a category or supplier that is not
 * in the list has no factor afterwards.
 */
final class UpdatePriceSettingsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $factor = ['required', 'numeric', 'min:'.PriceRounding::MIN_FACTOR, 'max:'.PriceRounding::MAX_FACTOR, 'decimal:0,4'];

        return [
            'version' => ['nullable', 'string', 'max:64'],
            'default_factor' => ['nullable', 'numeric', 'min:'.PriceRounding::MIN_FACTOR, 'max:'.PriceRounding::MAX_FACTOR, 'decimal:0,4'],
            'rounding_mode' => ['required', 'string', Rule::in(array_keys(PriceRounding::MODES))],
            'rounding_direction' => ['required', 'string', Rule::in(array_keys(PriceRounding::DIRECTIONS))],
            'categories' => ['present', 'array', 'max:500'],
            'categories.*' => ['array:id,factor'],
            'categories.*.id' => ['required', 'uuid', 'distinct'],
            'categories.*.factor' => $factor,
            'suppliers' => ['present', 'array', 'max:500'],
            'suppliers.*' => ['array:id,factor'],
            'suppliers.*.id' => ['required', 'uuid', 'distinct'],
            'suppliers.*.factor' => $factor,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'default_factor.min' => ArticleText::get('factor_range'),
            'default_factor.max' => ArticleText::get('factor_range'),
            'categories.*.factor.min' => ArticleText::get('factor_range'),
            'categories.*.factor.max' => ArticleText::get('factor_range'),
            'suppliers.*.factor.min' => ArticleText::get('factor_range'),
            'suppliers.*.factor.max' => ArticleText::get('factor_range'),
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
                $categories = array_keys($this->factors('categories'));
                if ($categories !== [] && Category::query()->whereIn('id', $categories)->count() !== count($categories)) {
                    $validator->errors()->add('categories', ArticleText::get('factor_category_unknown'));
                }
                $suppliers = array_keys($this->factors('suppliers'));
                if (count(app(SupplierDirectory::class)->existing($suppliers)) !== count($suppliers)) {
                    $validator->errors()->add('suppliers', ArticleText::get('supplier_unknown'));
                }
            },
        ];
    }

    /**
     * Id to factor (four decimals) for `categories` or `suppliers`.
     *
     * @return array<string, string>
     */
    public function factors(string $list): array
    {
        $factors = [];
        foreach ($this->array($list) as $row) {
            if (is_array($row) && is_string($row['id'] ?? null) && is_numeric($row['factor'] ?? null)) {
                $factors[$row['id']] = number_format((float) $row['factor'], 4, '.', '');
            }
        }

        return $factors;
    }

    public function defaultFactor(): ?string
    {
        return $this->filled('default_factor') ? number_format((float) $this->string('default_factor')->toString(), 4, '.', '') : null;
    }
}
