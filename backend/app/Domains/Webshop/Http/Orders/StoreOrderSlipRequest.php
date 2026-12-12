<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderSlips;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The customer's own packing slip (ADR 0083): the body is the PDF itself (Content-Type application/pdf), `pages` in
 * the query is the count of the shop that rebuilt it, `customer_id` names the signed-in customer (OrderAccess).
 */
final class StoreOrderSlipRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['sometimes', 'nullable', 'uuid'],
            'pages' => ['required', 'integer', 'min:1', 'max:'.OrderSlips::MAX_PAGES],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! str_starts_with(strtolower((string) $this->header('Content-Type')), 'application/pdf')) {
                $validator->errors()->add('file', __('webshop.slip_invalid'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['pages' => "pagina's"];
    }

    /** The PDF as sent. */
    public function pdf(): string
    {
        return (string) $this->getContent();
    }
}
