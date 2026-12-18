<?php

namespace App\Domains\Webshop\Http\StockAlerts;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of SubscribeStockAlertController.
 */
final class SubscribeStockAlertRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'max:64'], 'email' => ['required', 'email:rfc', 'max:200']];
    }
}
