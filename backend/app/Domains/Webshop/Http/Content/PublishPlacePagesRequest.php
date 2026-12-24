<?php

namespace App\Domains\Webshop\Http\Content;

use App\Domains\Webshop\Content\ContentSanitizer;
use Illuminate\Foundation\Http\FormRequest;

/** The place pages to publish, by their name in the address, each with the version that the sender knows. */
final class PublishPlacePagesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'places' => ['required', 'array', 'list', 'min:1', 'max:'.ContentSanitizer::MAX_PAGES],
            'places.*.slug' => ['required', 'string', 'max:80'],
            'places.*.seen' => ['present', 'nullable', 'string', 'max:40'],
        ];
    }

    /**
     * @return array<string, string|null> The known `updated_at` by slug.
     */
    public function seen(): array
    {
        /** @var list<array{slug: string, seen: string|null}> $places */
        $places = $this->validated('places');

        return array_column($places, 'seen', 'slug');
    }
}
