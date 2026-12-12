<?php

namespace App\Domains\WorkOrders\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The day of "Mijn dag": a date (default today) and whether the whole crew is shown.
 */
final class MyDayRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'all' => ['nullable', 'boolean'],
        ];
    }
}
