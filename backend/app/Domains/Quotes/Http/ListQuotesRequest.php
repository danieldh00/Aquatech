<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of the quote list: search (number, title, customer), status, archive (hide, also show, only), all users or
 * only the own quotes, and the page.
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
            'archive' => ['nullable', Rule::in(['verberg', 'toon', 'alleen'])],
            'all' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    public function filter(string $key): string
    {
        return $this->string($key)->trim()->toString();
    }

    /** `verberg` (default), `toon` or `alleen`; the older boolean `archived` still means `alleen`. */
    public function archiveMode(): string
    {
        if ($this->filter('archive') !== '') {
            return $this->filter('archive');
        }

        return $this->boolean('archived') ? 'alleen' : 'verberg';
    }

    /** Whether the quotes of other users are wanted: only a staff member with `offertes.alle` gets them, and only when not switched off. */
    public function wantsAll(): bool
    {
        return ! $this->has('all') || $this->boolean('all');
    }

    public function pageNumber(): int
    {
        return max(1, $this->integer('page', 1));
    }
}
