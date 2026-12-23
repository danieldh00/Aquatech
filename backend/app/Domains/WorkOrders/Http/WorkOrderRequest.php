<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderBook;
use App\Domains\WorkOrders\WorkOrderData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new or changed work order. The document (`data`: steps, material, report) is cleaned by WorkOrderData; the
 * planning fields only count for whoever has the right `planning` (WorkOrderBook::update drops them otherwise).
 *
 * @phpstan-import-type Input from WorkOrderBook
 */
final class WorkOrderRequest extends FormRequest
{
    /** Whoever sees project amounts may set the prices of a work order; for anyone else they stay as they are. */
    public const string PRICES = 'gegevens.projectbedragen';

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'quote_id' => ['nullable', 'uuid'],
            'order_id' => ['nullable', 'uuid', 'prohibits:quote_id'],
            'title' => ['sometimes', 'nullable', 'string', 'max:200'],
            'customer' => ['sometimes', 'array:name,contact,address,email,phone'],
            'customer.*' => ['nullable', 'string', 'max:400'],
            'customer_id' => ['sometimes', 'nullable', 'uuid'],
            'assignee_id' => ['sometimes', 'nullable', 'uuid'],
            'status' => ['sometimes', 'string', Rule::in(array_keys(WorkOrder::STATUSES))],
            'planned_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'start_time' => ['sometimes', 'nullable', 'date_format:H:i'],
            'end_time' => ['sometimes', 'nullable', 'date_format:H:i'],
            'days' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'crew' => ['sometimes', 'nullable', 'string', 'max:200'],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'site_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'internal_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'data' => ['sometimes', 'array'],
            'data.steps' => ['sometimes', 'array', 'max:200'],
            'data.materials' => ['sometimes', 'array', 'max:400'],
            'data.workshop_hours' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'data.other_costs' => ['sometimes', 'array', 'max:'.WorkOrderData::MAX_OTHER_COSTS],
            'revision' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * The quote to plan, or null for a work order on its own.
     */
    public function quoteId(): ?string
    {
        $id = $this->input('quote_id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * The sales order to make a work order from, or null.
     */
    public function orderId(): ?string
    {
        $id = $this->input('order_id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * The validated fields as input for WorkOrderBook.
     *
     * @return Input
     */
    public function workOrderInput(): array
    {
        $input = [];
        foreach (['title', 'crew', 'instructions', 'site_notes', 'internal_note', 'status'] as $field) {
            if ($this->has($field)) {
                $input[$field] = $this->string($field)->toString();
            }
        }
        foreach (['customer_id', 'assignee_id', 'planned_date', 'start_time', 'end_time'] as $field) {
            if ($this->has($field)) {
                $value = $this->input($field);
                $input[$field] = is_string($value) && $value !== '' ? $value : null;
            }
        }
        if ($this->has('days')) {
            $input['days'] = $this->integer('days');
        }
        if ($this->filled('revision')) {
            $input['revision'] = $this->integer('revision');
        }
        $customer = $this->input('customer');
        if (is_array($customer)) {
            $input['customer'] = [];
            foreach (array_keys(WorkOrderBook::CUSTOMER_FIELDS) as $field) {
                $input['customer'][$field] = is_string($customer[$field] ?? null) ? $customer[$field] : '';
            }
        }
        $data = $this->input('data');
        if (is_array($data)) {
            $input['data'] = $data;
        }

        return $input;
    }
}
