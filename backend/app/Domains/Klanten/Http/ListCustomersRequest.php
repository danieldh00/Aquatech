<?php

namespace App\Domains\Klanten\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query of the customer list: search text, group, archive view and the page.
 */
final class ListCustomersRequest extends FormRequest
{
    /** Groups of the filter: the two customer groups plus wholesale customers and open business requests. */
    public const array GROUPS = ['particulier', 'zakelijk', 'groothandel', 'aanvraag'];

    public const string ARCHIVE_HIDE = 'verberg';

    public const string ARCHIVE_ONLY = 'alleen';

    public const string ARCHIVE_ALL = 'alles';

    private const int DEFAULT_PER_PAGE = 50;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'group' => ['nullable', 'string', Rule::in(self::GROUPS)],
            'archive' => ['nullable', 'string', Rule::in([self::ARCHIVE_HIDE, self::ARCHIVE_ONLY, self::ARCHIVE_ALL])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }

    /**
     * The search words (at most five), so "jansen nunspeet" finds a customer with both.
     *
     * @return list<string>
     */
    public function words(): array
    {
        $words = preg_split('/\s+/u', $this->string('q')->trim()->toString(), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice($words, 0, 5);
    }

    public function group(): string
    {
        return $this->string('group')->toString();
    }

    public function archive(): string
    {
        $archive = $this->string('archive')->toString();

        return $archive === '' ? self::ARCHIVE_HIDE : $archive;
    }

    public function pageNumber(): int
    {
        return max(1, $this->integer('page', 1));
    }

    public function perPage(): int
    {
        return max(1, $this->integer('per_page', self::DEFAULT_PER_PAGE));
    }
}
