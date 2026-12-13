<?php

namespace App\Domains\Settings\Http;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/** The period of the AI costs: `from` and `to` (dates, both inclusive, Europe/Amsterdam); default the last 30 days. */
final class AiUsageRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }

    public function start(): CarbonImmutable
    {
        $from = $this->input('from');

        return is_string($from) && $from !== '' ? CarbonImmutable::parse($from, 'Europe/Amsterdam')->startOfDay()->utc() : CarbonImmutable::now('Europe/Amsterdam')->subDays(29)->startOfDay()->utc();
    }

    public function end(): CarbonImmutable
    {
        $to = $this->input('to');

        return is_string($to) && $to !== '' ? CarbonImmutable::parse($to, 'Europe/Amsterdam')->endOfDay()->utc() : CarbonImmutable::now('Europe/Amsterdam')->endOfDay()->utc();
    }
}
