<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\Brand;
use App\Domains\Articles\Category;
use App\Domains\Suppliers\Supplier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The selection of the specifications download: a category (with its subcategories), optionally a brand or supplier,
 * and whether only articles with an empty attribute come along.
 */
final class ExportSpecsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'category_id' => ['required', 'uuid'],
            'brand_id' => ['nullable', 'uuid'],
            'supplier_id' => ['nullable', 'uuid'],
            'only_empty' => ['nullable', 'boolean'],
        ];
    }

    /**
     * The chosen category, brand and supplier must exist in this organisation (the models filter on it).
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                if (! Category::query()->whereKey($this->categoryId())->exists()) {
                    $validator->errors()->add('category_id', __('validation.exists', ['attribute' => 'categorie']));
                }
                if ($this->brandId() !== null && ! Brand::query()->whereKey($this->brandId())->exists()) {
                    $validator->errors()->add('brand_id', __('validation.exists', ['attribute' => 'merk']));
                }
                if ($this->supplierId() !== null && ! Supplier::query()->whereKey($this->supplierId())->exists()) {
                    $validator->errors()->add('supplier_id', __('validation.exists', ['attribute' => 'leverancier']));
                }
            },
        ];
    }

    public function categoryId(): string
    {
        return $this->string('category_id')->toString();
    }

    public function brandId(): ?string
    {
        return $this->filled('brand_id') ? $this->string('brand_id')->toString() : null;
    }

    public function supplierId(): ?string
    {
        return $this->filled('supplier_id') ? $this->string('supplier_id')->toString() : null;
    }
}
