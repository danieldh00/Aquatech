<?php

namespace App\Domains\Webshop\Http\Content;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * A picture for the webshop content as a file upload (multipart, field `image`). Type and size are checked on the
 * content by ShopImages::add; a file above 4 MB gets a clear message there (413).
 */
final class UploadShopImageRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['image' => ['required', 'file', 'max:8192']];
    }

    /** The bytes of the picture. */
    public function bytes(): string
    {
        $file = $this->file('image');

        return $file instanceof UploadedFile ? (string) $file->get() : '';
    }

    /** The name of the file as the browser gave it. */
    public function fileName(): string
    {
        $file = $this->file('image');

        return $file instanceof UploadedFile ? $file->getClientOriginalName() : '';
    }
}
