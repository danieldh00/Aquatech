<?php

namespace App\Domains\Portal\Http;

use App\Domains\WorkOrders\Appointments;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The answer of a signed-in customer to an appointment: confirm, or another moment with a reason. Without a name the
 * name of the account is used.
 */
final class PortalAppointmentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'answer' => ['required', 'string', Rule::in(Appointments::ANSWERS)],
            'name' => ['nullable', 'string', 'max:120'],
            'reason' => ['nullable', 'string', 'max:1000', 'required_if:answer,'.Appointments::OTHER_MOMENT],
        ];
    }

    /**
     * @return array{answer: string, name: string|null, reason: string}
     */
    public function answer(): array
    {
        return [
            'answer' => $this->string('answer')->toString(),
            'name' => $this->filled('name') ? $this->string('name')->trim()->toString() : null,
            'reason' => $this->string('reason')->trim()->toString(),
        ];
    }
}
