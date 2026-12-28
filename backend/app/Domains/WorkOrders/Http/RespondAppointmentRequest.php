<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\Appointments;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The answer of the customer on the appointment: confirm, or another moment with a reason; always a name and the moment
 * that was on the screen, so an old page never confirms a moment the customer did not see (Melding: TAK-0534).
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
            'moment' => ['required', 'array:planned_date,start_time,end_time,days'],
            'moment.planned_date' => ['nullable', 'string', 'max:10'],
            'moment.start_time' => ['nullable', 'string', 'max:5'],
            'moment.end_time' => ['nullable', 'string', 'max:5'],
            'moment.days' => ['required', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.required' => 'Vul uw naam in.', 'name.min' => 'Vul uw naam in.', 'reason.required_if' => 'Laat weten welk moment u beter uitkomt.',
            'moment.required' => 'Deze pagina is niet meer actueel. Laad hem opnieuw en geef dan uw antwoord.'];
    }

    /**
     * The moment the customer saw, in the form of Appointments::moment().
     *
     * @return array{date: string, startTime: string, endTime: string, days: int}
     */
    public function shown(): array
    {
        return [
            'date' => $this->string('moment.planned_date')->toString(),
            'startTime' => $this->string('moment.start_time')->toString(),
            'endTime' => $this->string('moment.end_time')->toString(),
            'days' => max(1, min(20, $this->integer('moment.days'))),
        ];
    }
}
