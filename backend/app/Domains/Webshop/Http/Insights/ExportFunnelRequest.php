<?php

namespace App\Domains\Webshop\Http\Insights;

use App\Domains\Webshop\Insights\ShopFunnel;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of ExportFunnelController.
 */
final class ExportFunnelRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['days' => ['nullable', 'integer', 'min:1', 'max:'.ShopFunnel::MAX_RANGE_DAYS]];
    }
}
