<?php

namespace App\Domains\Articles\Media\Http;

use App\Domains\Articles\ArticleText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * An upload with one file in the field `image` or `document`. Only the size is checked here (the limit of the
 * type); what is inside the file is checked by the media service.
 */
final class UploadRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'image' => ['sometimes', 'file', 'max:3000'],
            'document' => ['sometimes', 'file', 'max:10000'],
            'thumb' => ['sometimes', 'file', 'max:100'],
        ];
    }

    /** The optional small picture that came with the picture, or null. */
    public function thumbBytes(): ?string
    {
        $file = $this->file('thumb');
        $bytes = $file instanceof UploadedFile ? $file->get() : false;

        return is_string($bytes) && $bytes !== '' ? $bytes : null;
    }

    /**
     * The uploaded file as bytes and a name.
     *
     * @return array{bytes: string, name: string}
     */
    public function uploaded(string $field): array
    {
        $file = $this->file($field);
        $bytes = $file instanceof UploadedFile ? $file->get() : false;
        if (! $file instanceof UploadedFile || ! is_string($bytes)) {
            throw ValidationException::withMessages([$field => [ArticleText::get('upload_missing')]]);
        }

        return ['bytes' => $bytes, 'name' => $file->getClientOriginalName()];
    }
}
