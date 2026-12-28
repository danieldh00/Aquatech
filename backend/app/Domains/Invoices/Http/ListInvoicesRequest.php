<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\Invoice;
use App\Domains\Quotes\Quote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of the invoice list: search (number, customer, reference), status (also "open", "te_laat" and "niet_verstuurd"), kind,
 * period, customer or debtor, the sort and the page.
 */
final class ListInvoicesRequest extends FormRequest
{
    /** The sortable columns of the overview: the key of the screen and the database column(s) behind it (the number is year first, then sequence). */
    public const array SORTS = [
        'number' => 'number_year, number_sequence', 'date' => 'invoice_date', 'customer' => 'customer_name', 'status' => 'status', 'due' => 'due_date',
        'excl' => 'excl_cents', 'total' => 'total_cents', 'sent' => 'sent_at',
    ];

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([...array_keys(Invoice::STATUSES), 'open', 'te_laat', 'niet_verstuurd'])],
            'kind' => ['nullable', Rule::in(array_keys(Invoice::KINDS))],
            'sales_kind' => ['nullable', Rule::in(array_keys(Quote::KINDS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'customer_id' => ['nullable', 'uuid'],
            'debtor_id' => ['nullable', 'uuid'],
            'sort' => ['nullable', Rule::in(array_keys(self::SORTS))],
            'dir' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:300'],
        ];
    }

    public function filter(string $key): string
    {
        return $this->string($key)->trim()->toString();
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

    public function perPage(): int
    {
        return max(1, $this->integer('per_page', 50));
    }
}
