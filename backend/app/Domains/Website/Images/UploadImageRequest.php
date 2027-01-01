<?php

namespace App\Domains\Website\Images;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** An image for the website (multipart, field `photo`). ImageLibrary checks the kind and the size by the content. */
final class UploadImageRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['photo' => ['required', 'file', 'max:11264']];
    }

    public function photo(): UploadedFile
    {
        $file = $this->file('photo');

        return $file instanceof UploadedFile ? $file : abort(422);
    }
}
