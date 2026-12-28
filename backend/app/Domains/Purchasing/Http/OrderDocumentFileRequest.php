<?php

namespace App\Domains\Purchasing\Http;

use Illuminate\Foundation\Http\FormRequest;

/** An uploaded document to read or keep (a PDF or photo of at most MAX_KILOBYTES under `file`). */
final class OrderDocumentFileRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.ReadOrderDocumentController::MAX_KILOBYTES],
            // The supplier chosen on the form, when there is one: it goes before the name on the document.
            'supplier_id' => ['nullable', 'uuid'],
        ];
    }

    /** The bytes of the uploaded file; empty when it cannot be read. */
    public function bytes(): string
    {
        $path = $this->file('file')?->getRealPath();
        $bytes = is_string($path) ? file_get_contents($path) : false;

        return is_string($bytes) ? $bytes : '';
    }
}
