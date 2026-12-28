<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteStates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of the quote list: search (number, title, customer), status, archive (hide, also show, only), all users or
 * only the own quotes, the sort and the page.
 */
final class ListQuotesRequest extends FormRequest
{
    public const int PER_PAGE = 50;

    /** The archive choice that shows the deleted quotes only. */
    public const string DELETED = 'verwijderd';

    /** The sortable columns of the overview: the key of the screen and the database column behind it. */
    public const array SORTS = [
        'number' => 'number', 'title' => 'title', 'status' => 'status', 'kind' => 'kind', 'excl' => 'excl_cents', 'incl' => 'total_cents',
        'valid' => 'valid_until', 'updated' => 'updated_at',
    ];

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([...array_keys(Quote::STATUSES), ...QuoteStates::ALL])],
            'kind' => ['nullable', Rule::in(array_keys(Quote::KINDS))],
            'source' => ['nullable', Rule::in([Quote::SOURCE_WEBSHOP])],
            'archived' => ['nullable', 'boolean'],
            // The deleted quotes are for whoever may delete and restore them.
            'archive' => ['nullable', Rule::in(['verberg', 'toon', 'alleen', ...(QuoteAccess::user($this)->hasRight('offertes.volledig') ? [self::DELETED] : [])])],
            'all' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(array_keys(self::SORTS))],
            'dir' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    public function filter(string $key): string
    {
        return $this->string($key)->trim()->toString();
    }

    /** `verberg` (default), `toon`, `alleen` or `verwijderd`; the older boolean `archived` still means `alleen`. */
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

    /** The chosen sort column, or null for the default (newest first). */
    public function sortColumn(): ?string
    {
        $key = $this->filter('sort');

        return $key === '' ? null : (self::SORTS[$key] ?? null);
    }

    public function sortDescending(): bool
    {
        return $this->filter('dir') === 'desc';
    }

    public function pageNumber(): int
    {
        return max(1, $this->integer('page', 1));
    }
}
