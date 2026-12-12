<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Webshop\CategoryDiscount;
use App\Domains\Webshop\WebshopText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The full list of category discounts; it replaces the stored list. Every category once, and only categories of the
 * organisation.
 */
final class UpdateCategoryDiscountsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'rules' => ['present', 'array', 'max:500'],
            'rules.*' => ['array:category_id,discount_bp'],
            'rules.*.category_id' => ['required', 'uuid', 'distinct'],
            'rules.*.discount_bp' => ['required', 'integer', 'min:1', 'max:'.CategoryDiscount::MAX_BP],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['rules' => 'kortingen', 'rules.*.category_id' => 'categorie', 'rules.*.discount_bp' => 'korting'];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $known = app(ArticleDirectory::class)->categories();
            foreach ($this->rulesInput() as $index => $rule) {
                if (! isset($known[$rule['category_id']])) {
                    $validator->errors()->add("rules.{$index}.category_id", WebshopText::get('category_unknown'));
                }
            }
        }];
    }

    /**
     * @return list<array{category_id: string, discount_bp: int}>
     */
    public function rulesInput(): array
    {
        $rules = [];
        foreach ((array) $this->input('rules', []) as $rule) {
            if (is_array($rule) && is_string($rule['category_id'] ?? null) && is_numeric($rule['discount_bp'] ?? null)) {
                $rules[] = ['category_id' => $rule['category_id'], 'discount_bp' => (int) $rule['discount_bp']];
            }
        }

        return $rules;
    }
}
