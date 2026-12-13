<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Articles\PurchasePrices;
use App\Domains\Purchasing\DiscountRules;
use App\Domains\Purchasing\PurchasingText;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The full list of discount rules of a supplier: each rule an article or a category, with a percentage below 100.
 */
final class DiscountRulesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $tenantId = app(Tenancy::class)->id();

        return [
            'rules' => ['present', 'array', 'max:'.DiscountRules::MAX_RULES],
            'rules.*' => ['array:article_id,article_code,category_id,discount_pct'],
            'rules.*.article_code' => ['nullable', 'string', 'max:40'],
            'rules.*.article_id' => ['nullable', 'uuid', Rule::exists('articles', 'id')->where('tenant_id', $tenantId)->whereNull('archived_at')->where('is_group', false)],
            'rules.*.category_id' => ['nullable', 'uuid', Rule::exists('item_categories', 'id')->where('tenant_id', $tenantId)],
            'rules.*.discount_pct' => ['required', 'numeric', 'min:0', 'max:99.99', 'decimal:0,2'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $codes = $this->codes();
            $known = app(PurchasePrices::class)->idsByCode(array_values($codes));
            foreach ((array) $this->input('rules', []) as $index => $rule) {
                $article = is_array($rule) ? ($rule['article_id'] ?? null) : null;
                $category = is_array($rule) ? ($rule['category_id'] ?? null) : null;
                $code = $codes[$index] ?? null;
                if ((($article === null || $article === '') && $code === null) === ($category === null || $category === '')) {
                    $validator->errors()->add('rules.'.$index, PurchasingText::get('price_list.rule_target'));
                } elseif ($code !== null && ! isset($known[mb_strtoupper($code)])) {
                    $validator->errors()->add('rules.'.$index.'.article_code', PurchasingText::get('price_list.rule_unknown_code', ['code' => $code]));
                }
            }
            $this->resolved = $known;
        }];
    }

    /** @var array<string, string> upper-case article code to id, filled by the validation */
    private array $resolved = [];

    /**
     * Typed article codes per rule index.
     *
     * @return array<int|string, string>
     */
    private function codes(): array
    {
        $codes = [];
        foreach ((array) $this->input('rules', []) as $index => $rule) {
            $code = is_array($rule) ? ($rule['article_code'] ?? null) : null;
            if (is_string($code) && trim($code) !== '') {
                $codes[$index] = trim($code);
            }
        }

        return $codes;
    }

    /**
     * @return list<array{article_id: string|null, category_id: string|null, discount_pct: string}>
     */
    public function discountRules(): array
    {
        $rules = [];
        $codes = $this->codes();
        foreach ((array) $this->input('rules', []) as $index => $rule) {
            if (! is_array($rule)) {
                continue;
            }
            $article = isset($codes[$index]) ? ($this->resolved[mb_strtoupper($codes[$index])] ?? null) : ($rule['article_id'] ?? null);
            $category = $rule['category_id'] ?? null;
            $pct = $rule['discount_pct'] ?? 0;
            $rules[] = [
                'article_id' => is_string($article) && $article !== '' ? $article : null,
                'category_id' => is_string($category) && $category !== '' ? $category : null,
                'discount_pct' => number_format(is_numeric($pct) ? (float) $pct : 0.0, 2, '.', ''),
            ];
        }

        return $rules;
    }
}
