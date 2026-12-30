<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\MeasurementSettings;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The measurement IDs of the shop: Google Analytics 4, Clarity, Google Ads (ID with label) and Tag Manager; empty clears one, a
 * Google Ads or Tag Manager field that is not sent stays as it is.
 */
final class UpdateMeasurementRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            // An empty field arrives as null (empty strings are converted) and clears the ID.
            'analytics_id' => ['present', 'nullable', 'string', 'regex:'.MeasurementSettings::ANALYTICS_PATTERN],
            'clarity_id' => ['present', 'nullable', 'string', 'regex:'.MeasurementSettings::CLARITY_PATTERN],
            // Without the label Google Ads cannot tell which conversion a purchase is, so the two go together.
            'ads_id' => ['sometimes', 'nullable', 'required_with:ads_label', 'string', 'regex:'.MeasurementSettings::ADS_PATTERN],
            'ads_label' => ['sometimes', 'nullable', 'required_with:ads_id', 'string', 'regex:'.MeasurementSettings::ADS_LABEL_PATTERN],
            'tag_manager_id' => ['sometimes', 'nullable', 'string', 'regex:'.MeasurementSettings::TAG_MANAGER_PATTERN],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'analytics_id.regex' => 'Een Google Analytics-ID ziet eruit als G-ABC123DEF4.',
            'clarity_id.regex' => 'Een Clarity-project-ID bestaat uit 8 tot 12 kleine letters en cijfers.',
            'ads_id.regex' => 'Een Google Ads-ID ziet eruit als AW-123456789.',
            'ads_id.required_with' => 'Vul bij het conversielabel ook het Google Ads-ID in.',
            'ads_label.regex' => 'Neem alleen het label over, het deel na de schuine streep in AW-123456789/AbC-dEfGhIjK.',
            'ads_label.required_with' => 'Vul bij het Google Ads-ID ook het conversielabel in.',
            'tag_manager_id.regex' => 'Een Tag Manager-ID ziet eruit als GTM-ABC1234.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['analytics_id' => 'Google Analytics-ID', 'clarity_id' => 'Clarity-project-ID', 'ads_id' => 'Google Ads-ID', 'ads_label' => 'conversielabel', 'tag_manager_id' => 'Tag Manager-ID'];
    }

    /**
     * The IDs that were sent, an emptied field as an empty text.
     *
     * @return array<string, string>
     */
    public function ids(): array
    {
        $ids = [];
        foreach ($this->safe()->all() as $field => $id) {
            $ids[(string) $field] = is_string($id) ? $id : '';
        }

        return $ids;
    }
}
