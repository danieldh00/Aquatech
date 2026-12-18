<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrderEvent;
use App\Domains\Purchasing\PurchaseOrderTimeline;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** POST /api/purchasing/conversations: supplier, optional order, topic, channel, text, moment and the dates to change. */
final class StoreConversationRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'supplier_id' => ['required', 'uuid'],
            'purchase_order_id' => ['nullable', 'uuid'],
            'topic' => ['required', 'string', Rule::in(array_keys(PurchaseOrderEvent::TOPICS))],
            'channel' => ['required', 'string', Rule::in(PurchaseOrderEvent::CHANNELS)],
            'body' => ['required', 'string', 'max:5000'],
            'occurred_at' => ['required', 'date', 'after:2000-01-01', 'before:+1 day'],
            'dates' => ['nullable', 'array:'.implode(',', array_keys(PurchaseOrderTimeline::DATE_FIELDS))],
        ];

        return [...$rules, ...UpdateOrderDatesRequest::dateRules()];
    }
}
