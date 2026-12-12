<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of the invoice list: search (number, customer, reference), status (also "open" and "te_laat"), kind,
 * period, customer or debtor, and the page.
 */
final class ListInvoicesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([...array_keys(Invoice::STATUSES), 'open', 'te_laat'])],
            'kind' => ['nullable', Rule::in(array_keys(Invoice::KINDS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'customer_id' => ['nullable', 'uuid'],
            'debtor_id' => ['nullable', 'uuid'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:300'],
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

    public function perPage(): int
    {
        return max(1, $this->integer('per_page', 50));
    }
}
