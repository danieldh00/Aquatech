<?php

namespace App\Domains\PriceAgreements\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\PriceAgreements\PriceAgreementText;
use App\Domains\PriceAgreements\PriceGroup;
use App\Domains\PriceAgreements\PriceGroupRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The whole matrix of Beheer > Prijsafspraken: every filled-in cell (group x category) with a signed adjustment in
 * basis points. It replaces the stored matrix; an empty cell is not sent (it inherits).
 */
final class UpdatePriceGroupRulesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'version' => ['nullable', 'string', 'max:64'],
            'rules' => ['present', 'array', 'max:5000'],
            'rules.*' => ['array:price_group_id,category_id,adjustment_bp'],
            'rules.*.price_group_id' => ['required', 'uuid'],
            'rules.*.category_id' => ['required', 'uuid'],
            'rules.*.adjustment_bp' => ['required', 'integer', 'min:'.PriceGroupRule::MIN_BP, 'max:'.PriceGroupRule::MAX_BP],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['rules.*.price_group_id' => 'prijsgroep', 'rules.*.category_id' => 'categorie', 'rules.*.adjustment_bp' => 'percentage'];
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
            $categories = app(ArticleDirectory::class)->categories();
            $groups = PriceGroup::query()->pluck('id')->flip()->all();
            $seen = [];
            foreach ($this->rulesInput() as $index => $rule) {
                if (! isset($groups[$rule['price_group_id']])) {
                    $validator->errors()->add("rules.{$index}.price_group_id", PriceAgreementText::get('group_unknown'));
                }
                if (! isset($categories[$rule['category_id']])) {
                    $validator->errors()->add("rules.{$index}.category_id", PriceAgreementText::get('category_unknown'));
                }
                $key = $rule['price_group_id'].'|'.$rule['category_id'];
                if (isset($seen[$key])) {
                    $validator->errors()->add("rules.{$index}.category_id", __('validation.distinct', ['attribute' => 'categorie']));
                }
                $seen[$key] = true;
            }
        }];
    }

    /** The version of the matrix the page loaded; null when it does not say. */
    public function version(): ?string
    {
        return $this->filled('version') ? $this->string('version')->toString() : null;
    }

    /**
     * @return list<array{price_group_id: string, category_id: string, adjustment_bp: int}>
     */
    public function rulesInput(): array
    {
        $rules = [];
        foreach ((array) $this->input('rules', []) as $rule) {
            if (is_array($rule) && is_string($rule['price_group_id'] ?? null) && is_string($rule['category_id'] ?? null) && is_numeric($rule['adjustment_bp'] ?? null)) {
                $rules[] = ['price_group_id' => $rule['price_group_id'], 'category_id' => $rule['category_id'], 'adjustment_bp' => (int) $rule['adjustment_bp']];
            }
        }

        return $rules;
    }
}
