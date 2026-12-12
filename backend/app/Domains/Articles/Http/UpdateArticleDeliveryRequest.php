<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\DeliveryRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The delivery rules and own lead time of an article (ADR 0093); the list replaces the old one. A lead time has both
 * a minimum and a maximum, or neither.
 */
final class UpdateArticleDeliveryRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...DeliveryRules::validation('delivery_rules'),
            'lead_days_min' => ['present', 'nullable', 'integer', 'min:0', 'max:'.DeliveryRules::MAX_LEAD_DAYS, 'required_with:lead_days_max'],
            'lead_days_max' => ['present', 'nullable', 'integer', 'max:'.DeliveryRules::MAX_LEAD_DAYS, 'required_with:lead_days_min', 'gte:lead_days_min'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['delivery_rules' => 'levermethodes', 'lead_days_min' => 'levertijd vanaf', 'lead_days_max' => 'levertijd tot'];
    }

    /**
     * @return list<array{method: string, min_qty: int, max_qty: int|null}>
     */
    public function deliveryRules(): array
    {
        return DeliveryRules::clean($this->input('delivery_rules'));
    }

    public function leadDaysMin(): ?int
    {
        return $this->filled('lead_days_min') ? $this->integer('lead_days_min') : null;
    }

    public function leadDaysMax(): ?int
    {
        return $this->filled('lead_days_max') ? $this->integer('lead_days_max') : null;
    }
}
