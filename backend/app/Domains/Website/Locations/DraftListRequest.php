<?php

namespace App\Domains\Website\Locations;

use Illuminate\Foundation\Http\FormRequest;

/** GET /api/website/drafts: the page of the list. */
final class DraftListRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['page' => ['nullable', 'integer', 'between:1,100000']];
    }
}
