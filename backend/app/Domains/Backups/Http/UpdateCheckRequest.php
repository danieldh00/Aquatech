<?php

namespace App\Domains\Backups\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The schedule of the check of the Drive copy: on/off, weekday (0 = Sunday) and time (Europe/Amsterdam).
 */
final class UpdateCheckRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'day' => ['required', 'integer', 'between:0,6'],
            'time' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['enabled' => 'aan/uit', 'day' => 'dag', 'time' => 'tijd'];
    }

    /**
     * @return array{enabled: bool, day: int, time: string}
     */
    public function schedule(): array
    {
        return ['enabled' => $this->boolean('enabled'), 'day' => $this->integer('day'), 'time' => $this->string('time')->toString()];
    }
}
