<?php

namespace App\Domains\Purchasing\Http;

use Illuminate\Foundation\Http\FormRequest;

/** The tracking code of a purchase order (letters, digits and . _ / - only; empty clears it). */
final class UpdateOrderTrackingRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['code' => ['present', 'nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9 ._\/-]*$/']];
    }
}
