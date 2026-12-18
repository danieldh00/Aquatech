<?php

namespace App\Domains\Orderpick\Http;

use Illuminate\Foundation\Http\FormRequest;

/** POST pre-pick slips: the ids of the orders (at most MAX_ORDERS). */
final class PrePickSlipsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['ids' => ['required', 'array', 'min:1', 'max:'.PrePickSlipsController::MAX_ORDERS], 'ids.*' => ['required', 'uuid']];
    }
}
