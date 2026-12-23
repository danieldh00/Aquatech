<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Articles\InstallationTimes;
use Illuminate\Foundation\Http\FormRequest;

final class SaveInstallTimeRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'minutes_hundredths' => ['required', 'integer', 'min:0', 'max:'.InstallationTimes::MAX],
            'replace' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['minutes_hundredths' => 'installatietijd'];
    }
}
