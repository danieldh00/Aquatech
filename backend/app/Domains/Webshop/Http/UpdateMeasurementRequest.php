<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\MeasurementSettings;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The measurement IDs of the shop: a Google Analytics 4 ID (G-...) and a Clarity project ID; empty clears one.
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
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['analytics_id' => 'Google Analytics-ID', 'clarity_id' => 'Clarity-project-ID'];
    }
}
