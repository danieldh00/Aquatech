<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Articles\DeliveryRules;
use App\Domains\Webshop\DeliveryTerms;
use App\Domains\Webshop\WebshopText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The full list of delivery rules per category (ADR 0093); it replaces the stored list. Every category once, and only
 * categories of the organisation. A category with an empty list has no rules.
 */
final class UpdateDeliveryRulesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'categories' => ['present', 'array', 'max:'.DeliveryTerms::MAX_CATEGORIES],
            'categories.*' => ['array:category_id,rules'],
            'categories.*.category_id' => ['required', 'uuid', 'distinct'],
            ...DeliveryRules::validation('categories.*.rules'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['categories' => 'categorieën', 'categories.*.category_id' => 'categorie', 'categories.*.rules' => 'levermethodes'];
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
            foreach (array_keys($this->byCategory()) as $index => $categoryId) {
                if (! isset($known[$categoryId])) {
                    $validator->errors()->add("categories.{$index}.category_id", WebshopText::get('category_unknown'));
                }
            }
        }];
    }

    /**
     * @return array<string, list<array{method: string, min_qty: int, max_qty: int|null}>>
     */
    public function byCategory(): array
    {
        $out = [];
        foreach ((array) $this->input('categories', []) as $entry) {
            if (is_array($entry) && is_string($entry['category_id'] ?? null)) {
                $out[strtolower($entry['category_id'])] = DeliveryRules::clean($entry['rules'] ?? []);
            }
        }

        return $out;
    }
}
