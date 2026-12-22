<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Quotes\Quote;
use App\Domains\Webshop\Orders\WebOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query of the order list in the app: search text (number, name, e-mail or quote number), status and the page.
 */
final class ListOrdersRequest extends FormRequest
{
    private const int DEFAULT_PER_PAGE = 50;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', Rule::in(WebOrder::STATUSES)],
            'source' => ['nullable', 'string', Rule::in(WebOrder::SOURCES)],
            'sales_kind' => ['nullable', 'string', Rule::in(array_keys(Quote::KINDS))],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }

    public function search(): string
    {
        return $this->string('q')->trim()->toString();
    }

    public function status(): ?string
    {
        return $this->filled('status') ? $this->string('status')->toString() : null;
    }

    public function source(): ?string
    {
        return $this->filled('source') ? $this->string('source')->toString() : null;
    }

    /** Handel or Installatie (ADR 0172), or null for both. */
    public function salesKind(): ?string
    {
        return $this->filled('sales_kind') ? $this->string('sales_kind')->toString() : null;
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
