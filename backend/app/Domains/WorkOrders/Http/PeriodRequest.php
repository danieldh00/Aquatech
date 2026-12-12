<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\Timesheet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The period of the timesheet (at most 400 days) and, for whoever has the right `planning`, optionally one employee.
 */
final class PeriodRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'user_id' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty() && ! Timesheet::validPeriod($this->string('from')->toString(), $this->string('to')->toString())) {
                    $validator->errors()->add('to', 'Kies een periode van hoogstens '.Timesheet::MAX_DAYS.' dagen.');
                }
            },
        ];
    }
}
