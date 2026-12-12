<?php

namespace App\Domains\StockCounts\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The lines of a count: filter (all, open, with difference, to recount), location, search on code or name, page.
 */
final class ListCountLinesRequest extends FormRequest
{
    public const array FILTERS = ['alle', 'open', 'verschillen', 'hertellen'];

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'filter' => ['nullable', 'string', Rule::in(self::FILTERS)],
            'location' => ['nullable', 'string', 'max:60'],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ];
    }

    public function filter(): string
    {
        return $this->filled('filter') ? $this->string('filter')->toString() : 'alle';
    }

    public function location(): ?string
    {
        return $this->has('location') ? $this->string('location')->trim()->toString() : null;
    }

    public function search(): string
    {
        return $this->string('q')->trim()->toString();
    }

    public function pageNumber(): int
    {
        return max(1, $this->integer('page', 1));
    }

    public function perPage(): int
    {
        return max(1, $this->integer('per_page', 100));
    }
}
