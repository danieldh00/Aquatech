<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\FollowUp\QuoteFollowUpSettings;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Beheer > Instellingen > Offerte-opvolging: on or off, after how many days without an answer, and how many reminders.
 */
final class QuoteFollowUpRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'after_days' => ['required', 'integer', 'min:'.QuoteFollowUpSettings::MIN_DAYS, 'max:'.QuoteFollowUpSettings::MAX_DAYS],
            'max_reminders' => ['required', 'integer', 'min:1', 'max:'.QuoteFollowUpSettings::MAX_REMINDERS],
        ];
    }
}
