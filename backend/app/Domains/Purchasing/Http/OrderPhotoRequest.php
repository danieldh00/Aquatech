<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrderPhotos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * A new photo of a purchase order (Melding: TAK-0036): the picture (`photo`, at most 3 MB, the browser shrinks it
 * first), the thumbnail made by the browser (`thumb`), what it shows (`kind`: pakbon, cmr or schade) and an optional
 * caption. What is inside the files is checked by PurchaseOrderPhotos.
 */
final class OrderPhotoRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'photo' => ['required', 'file', 'max:3000'],
            'thumb' => ['required', 'file', 'max:'.intdiv(PurchaseOrderPhotos::MAX_THUMB_BYTES, 1024)],
            'kind' => ['required', 'string', Rule::in(array_keys(PurchaseOrderPhotos::KINDS))],
            'caption' => ['nullable', 'string', 'max:300'],
        ];
    }

    /** The bytes of an uploaded file, or null when it is missing or unreadable. */
    public function bytes(string $field): ?string
    {
        $file = $this->file($field);
        $bytes = $file instanceof UploadedFile ? $file->get() : false;

        return is_string($bytes) ? $bytes : null;
    }
}
