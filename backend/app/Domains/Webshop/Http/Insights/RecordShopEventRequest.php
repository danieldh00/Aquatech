<?php

namespace App\Domains\Webshop\Http\Insights;

use App\Domains\Webshop\Insights\ShopFunnel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Input rules of RecordShopEventController.
 */
final class RecordShopEventRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['step' => ['required', 'string', Rule::in(ShopFunnel::SHOP_STEPS)]];
    }
}
