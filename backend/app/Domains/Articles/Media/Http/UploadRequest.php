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
    use ReadsSizedPictures;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'image' => ['sometimes', 'file', 'max:3000'],
            'document' => ['sometimes', 'file', 'max:10000'],
            ...$this->sizedRules(),
        ];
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
