<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The answer of the customer through the public link: accept (name, terms, drawn signature, chosen options) or
 * decline (optional reason). The version is the one the customer saw.
 */
final class RespondQuoteRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'answer' => ['required', Rule::in([Quote::ACCEPTED, Quote::REJECTED])],
            'name' => ['nullable', 'string', 'max:120'],
            'terms' => ['nullable', 'boolean'],
            'signature' => ['nullable', 'string', 'max:400000'],
            'options' => ['nullable', 'array', 'max:400'],
            'options.*' => ['string', 'max:40'],
            'reason' => ['nullable', 'string', 'max:500'],
            'version' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return array{answer: string, name: string|null, terms: bool, signature: string|null, options: list<string>, reason: string|null, version: string|null}
     */
    public function answer(): array
    {
        $options = [];
        foreach ((array) $this->input('options', []) as $option) {
            if (is_string($option)) {
                $options[] = $option;
            }
        }

        return [
            'answer' => $this->string('answer')->toString(),
            'name' => $this->filled('name') ? $this->string('name')->trim()->toString() : null,
            'terms' => $this->boolean('terms'),
            'signature' => $this->filled('signature') ? $this->string('signature')->toString() : null,
            'options' => $options,
            'reason' => $this->filled('reason') ? $this->string('reason')->trim()->toString() : null,
            'version' => $this->filled('version') ? $this->string('version')->toString() : null,
        ];
    }
}
