<?php

namespace App\Domains\Articles\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Asks which code a new article of a kind would get (shown while typing; the server builds it again when saving).
 */
final class CodeProposalRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'sub_group_id' => ['required', 'uuid'],
            'diameter' => ['nullable', 'string', 'max:4'],
            'thread' => ['nullable', 'string', 'max:20'],
            'is_group' => ['nullable', 'boolean'],
        ];
    }
}
