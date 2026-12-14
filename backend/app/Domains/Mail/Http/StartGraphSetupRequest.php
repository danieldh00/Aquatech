<?php

namespace App\Domains\Mail\Http;

use App\Domains\Mail\MailPatterns;
use Illuminate\Foundation\Http\FormRequest;

/** Start of the automatic Microsoft 365 mail setup: optionally the sender mailbox to set together with the app. */
final class StartGraphSetupRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'nullable', 'string', 'max:200', 'regex:'.MailPatterns::ADDRESS],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['from' => 'afzender'];
    }
}
