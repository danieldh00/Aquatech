<?php

namespace App\Domains\Website\Locations;

use Illuminate\Foundation\Http\FormRequest;

/** The drafts that somebody ticked. */
final class DraftsRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['ids' => ['required', 'array', 'list', 'max:'.LocationCopies::MAX_PLACES], 'ids.*' => ['uuid']];
    }

    /** @return list<string> */
    public function ids(): array
    {
        return array_values(array_filter((array) $this->validated('ids'), is_string(...)));
    }
}
