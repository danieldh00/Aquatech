<?php

namespace App\Domains\StockCounts\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The options of a count PDF: `only=differences` (statement: only lines with a difference) and `location` (form:
 * one location; an empty value means the lines without a location).
 */
final class CountDocumentRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'only' => ['nullable', 'string', 'in:differences'],
            'location' => ['nullable', 'string', 'max:60'],
        ];
    }

    public function onlyDifferences(): bool
    {
        return $this->string('only')->toString() === 'differences';
    }

    public function location(): ?string
    {
        return $this->has('location') ? $this->string('location')->trim()->toString() : null;
    }
}
