<?php

namespace App\Domains\Articles\Media\Http;

use App\Domains\Articles\Media\PictureSize;
use Illuminate\Http\UploadedFile;

/**
 * The optional smaller versions that come along with the picture of an article, one upload field per size.
 */
trait ReadsSizedPictures
{
    /**
     * @return array<string, list<mixed>>
     */
    protected function sizedRules(): array
    {
        $rules = [];
        foreach (PictureSize::cases() as $size) {
            $rules[$size->value] = ['sometimes', 'file', 'max:'.intdiv($size->maxBytes(), 1024)];
        }

        return $rules;
    }

    /**
     * The bytes per size that was sent, with the value of the size as key.
     *
     * @return array<string, string>
     */
    public function sizedBytes(): array
    {
        $sizes = [];
        foreach (PictureSize::cases() as $size) {
            $file = $this->file($size->value);
            $bytes = $file instanceof UploadedFile ? $file->get() : false;
            if (is_string($bytes) && $bytes !== '') {
                $sizes[$size->value] = $bytes;
            }
        }

        return $sizes;
    }
}
