<?php

namespace App\Domains\Website\Archive;

use Illuminate\Foundation\Http\FormRequest;

/** What somebody ticked in the archive of the website. */
class ArchiveItemsRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'list', 'max:100'],
            'items.*' => ['string', 'max:60'],
        ];
    }

    /** @return list<string> */
    public function items(): array
    {
        return array_values(array_filter((array) $this->validated('items'), is_string(...)));
    }
}
