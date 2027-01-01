<?php

namespace App\Domains\Website\Locations;

/** What one copy would say. */
final class PlacePreviewRequest extends ExampleRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'new' => ['required', 'string', 'regex:'.LocationCopies::PLACE]];
    }
}
