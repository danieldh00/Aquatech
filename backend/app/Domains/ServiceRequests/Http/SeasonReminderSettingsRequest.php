<?php

namespace App\Domains\ServiceRequests\Http;

use App\Domains\ServiceRequests\Season\SeasonReminderSettings;
use Illuminate\Foundation\Http\FormRequest;

/** The reminders as Beheer saves them (ADR 0092); SeasonReminderSettings::clean decides what stays. */
final class SeasonReminderSettingsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:'.SeasonReminderSettings::MAX_ITEMS],
            'items.*.key' => ['required', 'string', 'regex:/^[a-z0-9-]{1,30}$/', 'distinct'],
            'items.*.title' => ['required', 'string', 'max:100'],
            'items.*.month' => ['required', 'integer', 'between:1,12'],
            'items.*.day' => ['required', 'integer', 'between:1,31'],
            'items.*.text' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    public function items(): array
    {
        $items = [];
        foreach ((array) $this->input('items', []) as $item) {
            if (is_array($item)) {
                $items[] = $item;
            }
        }

        return $items;
    }
}
