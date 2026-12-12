<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\WorkLog;
use App\Domains\WorkOrders\WorkOrderHour;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Booked hours: a date with begin and end time (minus the break), or a number of minutes. `client_id` makes a repeated
 * request (offline queue, double tap) harmless; `user_id` books for a colleague (right `planning`).
 *
 * @phpstan-import-type HoursInput from WorkLog
 */
final class HoursRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'work_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'break_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'kind' => ['nullable', 'string', Rule::in(array_keys(WorkOrderHour::KINDS))],
            'step_id' => ['nullable', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:500'],
            'client_id' => ['nullable', 'string', 'max:64'],
            'user_id' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return HoursInput
     */
    public function hoursInput(): array
    {
        return [
            'work_date' => $this->string('work_date')->toString(),
            'start_time' => self::orNull($this->input('start_time')),
            'end_time' => self::orNull($this->input('end_time')),
            'break_minutes' => $this->integer('break_minutes'),
            'minutes' => $this->filled('minutes') ? $this->integer('minutes') : null,
            'kind' => $this->filled('kind') ? $this->string('kind')->toString() : 'werk',
            'step_id' => $this->string('step_id')->toString(),
            'note' => $this->string('note')->toString(),
            'client_id' => self::orNull($this->input('client_id')),
            'user_id' => self::orNull($this->input('user_id')),
        ];
    }

    private static function orNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
