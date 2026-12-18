<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrders;
use Illuminate\Foundation\Http\FormRequest;

/** POST direct receipt: the supplier, its reference and the counted lines (article and quantity). */
final class DirectReceiptRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'uuid'],
            'supplier_reference' => ['nullable', 'string', 'max:60'],
            'lines' => ['required', 'array', 'min:1', 'max:'.PurchaseOrders::MAX_LINES],
            'lines.*' => ['array:article_id,quantity'],
            'lines.*.article_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'regex:'.OrderRequest::QUANTITY, 'not_regex:/^0+(\.0+)?$/'],
        ];
    }
}
