<?php

namespace App\Domains\Articles\Media\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Whether a PDF is offered for download in the shop.
 */
final class UpdateDocumentRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['public' => ['required', 'boolean']];
    }
}
