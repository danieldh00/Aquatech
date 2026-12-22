<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of CompleteReturnController.
 */
final class CompleteReturnRequest extends FormRequest
{
    /** Paying money back takes the same right as a refund on the order itself. */
    public function authorize(): bool
    {
        $user = $this->user();

        return $this->integer('refund_cents') <= 0 || ($user instanceof User && $user->hasRight('verkooporders.terugbetalen'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'restock' => ['required', 'boolean'],
            'refund_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }
}
