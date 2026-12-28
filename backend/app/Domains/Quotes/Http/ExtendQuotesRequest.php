<?php

namespace App\Domains\Quotes\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The quotes that get a longer validity: at most one page of the list.
 */
final class ExtendQuotesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'list', 'min:1', 'max:'.ListQuotesRequest::PER_PAGE],
            'ids.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_values(array_filter($this->array('ids'), is_string(...)));
    }
}
