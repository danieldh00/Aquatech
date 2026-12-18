<?php

namespace App\Domains\ServiceRequests\Http;

use Illuminate\Foundation\Http\FormRequest;

/** The customer turns the season reminders on or off in the portal. */
final class SeasonReminderSubscriptionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['subscribed' => ['required', 'boolean']];
    }
}
