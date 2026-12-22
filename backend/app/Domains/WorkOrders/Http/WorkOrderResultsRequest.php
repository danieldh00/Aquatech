<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\WorkOrderCostingRecord;
use App\Domains\WorkOrders\WorkOrderResults;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The filters of "Resultaat per project": the period the work was finished in, a search text and the state of the nacalculatie.
 *
 * @phpstan-import-type Filters from WorkOrderResults
 */
final class WorkOrderResultsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', Rule::in([WorkOrderCostingRecord::CONCEPT, WorkOrderCostingRecord::FINAL])],
        ];
    }

    /**
     * @return Filters
     */
    public function filters(): array
    {
        $text = fn (string $field): ?string => $this->filled($field) ? $this->string($field)->toString() : null;

        return ['from' => $text('from'), 'to' => $text('to'), 'search' => $text('q') ?? '', 'status' => $text('status')];
    }
}
