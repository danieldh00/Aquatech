<?php

namespace App\Domains\Quotes\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Whether this one quote gets no reminder.
 */
final class QuoteReminderRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['off' => ['required', 'boolean']];
    }
}
