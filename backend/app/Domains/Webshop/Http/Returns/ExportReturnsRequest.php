<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Returns\WebReturn;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Input rules of ExportReturnsController.
 */
final class ExportReturnsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['status' => ['nullable', 'string', Rule::in(WebReturn::STATUSES)]];
    }
}
