<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\Appointments;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The answer of the customer on the appointment: confirm, or another moment with a reason; always a name.
 */
final class RespondAppointmentRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'answer' => ['required', 'string', Rule::in(Appointments::ANSWERS)],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'reason' => ['nullable', 'string', 'max:1000', 'required_if:answer,'.Appointments::OTHER_MOMENT],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.required' => 'Vul uw naam in.', 'name.min' => 'Vul uw naam in.', 'reason.required_if' => 'Laat weten welk moment u beter uitkomt.'];
    }
}
