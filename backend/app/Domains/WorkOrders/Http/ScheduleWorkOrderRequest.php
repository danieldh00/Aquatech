<?php

namespace App\Domains\WorkOrders\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Planning from the agenda: date, times, number of work days and the assignee.
 */
final class ScheduleWorkOrderRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'planned_date' => ['present', 'nullable', 'date_format:Y-m-d'],
            'start_time' => ['sometimes', 'nullable', 'date_format:H:i'],
            'end_time' => ['sometimes', 'nullable', 'date_format:H:i'],
            'days' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'assignee_id' => ['sometimes', 'nullable', 'uuid'],
        ];
    }

    /**
     * @return array{planned_date?: string|null, start_time?: string|null, end_time?: string|null, days?: int, assignee_id?: string|null}
     */
    public function scheduleInput(): array
    {
        $input = [];
        foreach (['planned_date', 'start_time', 'end_time', 'assignee_id'] as $field) {
            if ($this->has($field)) {
                $value = $this->input($field);
                $input[$field] = is_string($value) && $value !== '' ? $value : null;
            }
        }
        if ($this->has('days')) {
            $input['days'] = $this->integer('days');
        }

        return $input;
    }
}
