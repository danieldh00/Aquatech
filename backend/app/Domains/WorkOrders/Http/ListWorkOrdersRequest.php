<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Quotes\Quote;
use App\Domains\WorkOrders\WorkOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query of the work order list: search text, status (or "open" for everything not closed), only mine, a period of
 * planned dates (agenda), only the unplanned open ones (agenda: In te plannen), the quote, and the page.
 */
final class ListWorkOrdersRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', Rule::in([...array_keys(WorkOrder::STATUSES), 'open_all'])],
            'mine' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'quote_id' => ['nullable', 'uuid'],
            'assignee_id' => ['nullable', 'string', 'max:36'],
            'unplanned' => ['nullable', 'boolean'],
            'unlinked' => ['nullable', 'boolean'],
            'archief' => ['nullable', Rule::in(['verberg', 'toon', 'alleen'])],
            'sales_kind' => ['nullable', 'string', Rule::in(array_keys(Quote::KINDS))],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ];
    }

    /**
     * @return list<string>
     */
    public function words(): array
    {
        $words = preg_split('/\s+/u', $this->string('q')->trim()->toString(), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice($words, 0, 5);
    }
}
