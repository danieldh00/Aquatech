<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query of the order list: status (or `open`), supplier, origin, the creation date range and the page.
 */
final class ListOrdersRequest extends FormRequest
{
    public const string OPEN = 'open';

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::in([self::OPEN, ...PurchaseOrder::STATUSES])],
            'supplier_id' => ['nullable', 'uuid'],
            'origin' => ['nullable', 'string', Rule::in([PurchaseOrder::MANUAL, PurchaseOrder::PROPOSAL, PurchaseOrder::RECEIPT, PurchaseOrder::CUSTOMER_ORDER])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'q' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }

    public function status(): string
    {
        return $this->string('status')->toString();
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
