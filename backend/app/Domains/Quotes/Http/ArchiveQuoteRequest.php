<?php

namespace App\Domains\Quotes\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Archiving a quote or taking it back.
 */
final class ArchiveQuoteRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['archived' => ['required', 'boolean']];
    }
}
