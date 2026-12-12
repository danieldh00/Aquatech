<?php

namespace App\Domains\ServiceRequests\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * A photo with a melding: the picture (`photo`, at most 3 MB, the browser shrinks it first) and a thumbnail made by the
 * browser (`thumb`). What is inside the files is checked by ServiceRequests.
 */
final class ServiceRequestPhotoRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'photo' => ['required', 'file', 'max:3000'],
            'thumb' => ['required', 'file', 'max:300'],
        ];
    }

    public function bytes(string $field): ?string
    {
        $file = $this->file($field);
        $bytes = $file instanceof UploadedFile ? $file->get() : false;

        return is_string($bytes) ? $bytes : null;
    }
}
