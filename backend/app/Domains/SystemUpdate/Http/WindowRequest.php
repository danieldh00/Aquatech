<?php

namespace App\Domains\SystemUpdate\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The roll-out window for automatic updating: on/off and the times (HH:MM, Europe/Amsterdam).
 */
final class WindowRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'start' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'end' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['enabled' => 'aan/uit', 'start' => 'begintijd', 'end' => 'eindtijd'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['start.regex' => 'Geef de begintijd als UU:MM, bijvoorbeeld 22:00.', 'end.regex' => 'Geef de eindtijd als UU:MM, bijvoorbeeld 06:00.'];
    }
}
