<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\ShippingSettings;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The full shipping settings of the shop (ADR 0123): pickup, the default weight and the three delivery methods with
 * their rates per country. Amounts in cents incl. VAT; an empty lead time (null) means "lead time unknown".
 */
final class UpdateShippingRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'pickup' => ['required', 'array:enabled,label,note,lead_days,day_type'],
            'pickup.enabled' => ['required', 'boolean'],
            'pickup.label' => ['present', 'nullable', 'string', 'max:60'],
            'pickup.note' => ['present', 'nullable', 'string', 'max:300'],
            ...self::leadRules('pickup'),
            'default_weight_grams' => ['required', 'integer', 'min:0', 'max:100000'],
            'lead_help' => ['sometimes', 'nullable', 'string', 'max:'.ShippingSettings::MAX_LEAD_HELP],
            'carriers' => ['required', 'array:'.implode(',', ShippingSettings::CARRIERS)],
        ];
        foreach (ShippingSettings::CARRIERS as $carrier) {
            $base = "carriers.{$carrier}";
            $rules += [
                $base => ['required', 'array:enabled,label,lead_days,day_type,zones'],
                "{$base}.enabled" => ['required', 'boolean'],
                "{$base}.label" => ['present', 'nullable', 'string', 'max:60'],
                ...self::leadRules($base),
                "{$base}.zones" => ['present', 'array', 'max:'.ShippingSettings::MAX_ZONES],
                "{$base}.zones.*" => ['array:country,name,free_from_cents,tiers,qty_tiers'],
                "{$base}.zones.*.country" => ['required', 'string', 'regex:/^[A-Z]{2}$/', 'distinct'],
                "{$base}.zones.*.name" => ['present', 'nullable', 'string', 'max:60'],
                "{$base}.zones.*.free_from_cents" => ['required', 'integer', 'min:0', 'max:10000000'],
                "{$base}.zones.*.tiers" => ['present', 'array', 'max:'.ShippingSettings::MAX_TIERS],
                "{$base}.zones.*.tiers.*" => ['array:up_to_grams,price_cents'],
                "{$base}.zones.*.tiers.*.up_to_grams" => ['required', 'integer', 'min:1', 'max:1000000'],
                "{$base}.zones.*.tiers.*.price_cents" => ['required', 'integer', 'min:0', 'max:'.ShippingSettings::MAX_TIER_CENTS],
                "{$base}.zones.*.qty_tiers" => [$carrier === 'dpd' ? 'prohibited' : 'sometimes', 'array', 'max:'.ShippingSettings::MAX_TIERS],
                "{$base}.zones.*.qty_tiers.*" => ['array:up_to_qty,price_cents'],
                "{$base}.zones.*.qty_tiers.*.up_to_qty" => ['required', 'integer', 'min:1', 'max:1000000'],
                "{$base}.zones.*.qty_tiers.*.price_cents" => ['required', 'integer', 'min:0', 'max:'.ShippingSettings::MAX_QTY_TIER_CENTS],
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'default_weight_grams' => 'standaardgewicht',
            'lead_help' => 'uitleg bij de levertijd',
            'carriers.*.zones.*.country' => 'land',
            'carriers.*.zones.*.free_from_cents' => 'gratis vanaf',
            'carriers.*.zones.*.tiers.*.up_to_grams' => 'tot gewicht',
            'carriers.*.zones.*.tiers.*.price_cents' => 'tarief',
            'carriers.*.zones.*.qty_tiers.*.up_to_qty' => 'tot aantal',
            'carriers.*.zones.*.qty_tiers.*.price_cents' => 'tarief',
            '*.lead_days.min' => 'levertijd vanaf',
            '*.lead_days.max' => 'levertijd tot',
        ];
    }

    /**
     * The entered settings (cleaned by ShippingSettings when saving).
     *
     * @return array<mixed>
     */
    public function config(): array
    {
        return $this->safe()->only(['pickup', 'default_weight_grams', 'lead_help', 'carriers']);
    }

    /**
     * @return array<string, list<mixed>>
     */
    private static function leadRules(string $base): array
    {
        return [
            "{$base}.lead_days" => ['present', 'nullable', 'array:min,max'],
            "{$base}.lead_days.min" => ['required_with:'.$base.'.lead_days', 'integer', 'min:0', 'max:'.ShippingSettings::MAX_LEAD_DAYS],
            "{$base}.lead_days.max" => ['required_with:'.$base.'.lead_days', 'integer', 'gte:'.$base.'.lead_days.min', 'max:'.ShippingSettings::MAX_LEAD_DAYS],
            // Only a page that was open before the update still sends it (Melding: TAK-0633).
            "{$base}.day_type" => ['sometimes', 'string', 'max:20'],
        ];
    }
}
