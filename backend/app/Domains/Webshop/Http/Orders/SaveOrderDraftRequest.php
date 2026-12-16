<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderDraft;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A concept of a sales order (TAK-0040): the form as it is, kept as JSON, so it may be half filled in. Only the channel,
 * the customer (if chosen) and the size are checked here; confirming checks everything.
 */
final class SaveOrderDraftRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'source' => ['required', 'string', Rule::in(StoreManualOrderRequest::SOURCES)],
            'customer_id' => ['nullable', 'uuid'],
            'title' => ['nullable', 'string', 'max:160'],
            'data' => ['present', 'array'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (strlen((string) json_encode($this->input('data'))) > OrderDraft::MAX_BYTES) {
                $validator->errors()->add('data', 'Het concept is te groot.');
            }
        }];
    }

    /**
     * @return array<string, mixed>
     */
    public function draft(): array
    {
        $customer = $this->input('customer_id');
        $title = $this->input('title');

        return [
            'source' => $this->string('source')->toString(),
            'customer_id' => is_string($customer) && $customer !== '' ? $customer : null,
            'title' => is_string($title) ? trim($title) : '',
            'data' => $this->array('data'),
        ];
    }
}
