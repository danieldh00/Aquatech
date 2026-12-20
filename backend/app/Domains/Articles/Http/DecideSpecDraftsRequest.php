<?php

namespace App\Domains\Articles\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Body of POST /api/articles/{article}/specs/drafts: accept or reject the AI specifications that wait for a check,
 * the named ones or (no names) all of them.
 */
final class DecideSpecDraftsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(['accept', 'reject'])],
            'names' => ['nullable', 'array', 'min:1', 'max:50'],
            'names.*' => ['string', 'max:60'],
        ];
    }

    public function isAccept(): bool
    {
        return $this->string('action')->toString() === 'accept';
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        $names = $this->validated('names');

        return is_array($names) ? array_values(array_filter($names, is_string(...))) : [];
    }
}
