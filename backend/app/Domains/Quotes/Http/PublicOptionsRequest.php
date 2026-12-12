<?php

namespace App\Domains\Quotes\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The options the customer ticks on the public page, for the totals before answering.
 */
final class PublicOptionsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'options' => ['present', 'array', 'max:400'],
            'options.*' => ['string', 'max:40'],
        ];
    }

    /**
     * @return list<string>
     */
    public function options(): array
    {
        return array_values(array_filter((array) $this->input('options', []), is_string(...)));
    }
}
