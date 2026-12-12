<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of the quote list: search (number, title, customer), status, archived or not, and the page.
 */
final class ListQuotesRequest extends FormRequest
{
    public const int PER_PAGE = 50;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(Quote::STATUSES))],
            'archived' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    public function filter(string $key): string
    {
        return $this->string($key)->trim()->toString();
    }

    public function pageNumber(): int
    {
        return max(1, $this->integer('page', 1));
    }
}
