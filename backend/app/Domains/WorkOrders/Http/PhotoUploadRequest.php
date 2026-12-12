<?php

namespace App\Domains\WorkOrders\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * A new photo: the picture (`photo`, at most 3 MB, the browser shrinks it first) and optionally a thumbnail made by the
 * browser (`thumb`), with kind, caption, whether the customer sees it and when it was taken. What is inside the files is
 * checked by WorkOrderPhotos.
 */
final class PhotoUploadRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'photo' => ['required', 'file', 'max:3000'],
            'thumb' => ['nullable', 'file', 'max:300'],
            'kind' => ['nullable', 'string', 'in:voor,tijdens,oplevering'],
            'caption' => ['nullable', 'string', 'max:300'],
            'customer_visible' => ['nullable', 'boolean'],
            'taken_at' => ['nullable', 'date'],
        ];
    }

    public function bytes(string $field): ?string
    {
        $file = $this->file($field);
        $bytes = $file instanceof UploadedFile ? $file->get() : false;

        return is_string($bytes) ? $bytes : null;
    }

    /**
     * @return array{kind: string|null, caption: string|null, customer_visible: bool, taken_at: string|null}
     */
    public function details(): array
    {
        return [
            'kind' => $this->filled('kind') ? $this->string('kind')->toString() : null,
            'caption' => $this->filled('caption') ? $this->string('caption')->toString() : null,
            'customer_visible' => ! $this->has('customer_visible') || $this->boolean('customer_visible'),
            'taken_at' => $this->filled('taken_at') ? $this->string('taken_at')->toString() : null,
        ];
    }
}
