<?php

namespace App\Domains\Articles\Media\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * One picture for several articles at once (bulk edit, Melding: TAK-0051): the file in `image` (the browser shrank it
 * already) and the article ids in `ids`. At most 100 per call; the screen sends larger selections in parts.
 */
final class BulkImageRequest extends FormRequest
{
    public const int MAX = 100;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX],
            'ids.*' => ['required', 'uuid', 'distinct'],
            'image' => ['required', 'file', 'max:3000'],
            'thumb' => ['sometimes', 'file', 'max:100'],
        ];
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        $ids = $this->input('ids');

        return is_array($ids) ? array_values(array_filter($ids, is_string(...))) : [];
    }

    /**
     * The picture as bytes and a name, or null when it cannot be read.
     *
     * @return array{bytes: string, name: string}|null
     */
    public function picture(): ?array
    {
        $file = $this->file('image');
        $bytes = $file instanceof UploadedFile ? $file->get() : false;

        return $file instanceof UploadedFile && is_string($bytes) ? ['bytes' => $bytes, 'name' => $file->getClientOriginalName()] : null;
    }

    /** The optional small picture, or null. */
    public function thumbBytes(): ?string
    {
        $file = $this->file('thumb');
        $bytes = $file instanceof UploadedFile ? $file->get() : false;

        return is_string($bytes) && $bytes !== '' ? $bytes : null;
    }
}
