<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderSlips;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The customer's own packing slip (ADR 0093): the body is the PDF itself (Content-Type application/pdf), `pages` in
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
            // Refuse an oversized body on its declared length, before anything reads it.
            if ((int) $this->header('Content-Length', '0') > OrderSlips::MAX_BYTES) {
                $validator->errors()->add('file', __('webshop.slip_size'));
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

    /** The PDF as sent, read up to one byte past the limit (enough for OrderSlips::problem to refuse it). */
    public function pdf(): string
    {
        $stream = $this->getContent(true);

        return (string) stream_get_contents($stream, OrderSlips::MAX_BYTES + 1);
    }
}
