<?php

namespace App\Domains\Website\Images;

use Illuminate\Http\UploadedFile;

/** The lighter WebP that the browser made of a photo (multipart, field `photo`). */
final class LightenPhotoRequest extends PhotoPathRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'photo' => ['required', 'file', 'mimes:webp', 'max:10240']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['photo' => 'foto'];
    }

    public function photo(): UploadedFile
    {
        $file = $this->file('photo');

        return $file instanceof UploadedFile ? $file : abort(422);
    }
}
