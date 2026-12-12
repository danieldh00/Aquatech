<?php

namespace App\Domains\Monitoring\Http;

use App\Domains\Monitoring\MonitorIncident;
use Illuminate\Foundation\Http\FormRequest;

/** Filter and cursor of the history: state, `before` (an ISO moment) and the page size. */
final class ListIncidentsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'state' => ['sometimes', 'nullable', 'in:'.MonitorIncident::OPEN.','.MonitorIncident::RESOLVED],
            'before' => ['sometimes', 'nullable', 'date'],
            'limit' => ['sometimes', 'integer', 'between:1,500'],
        ];
    }

    public function state(): ?string
    {
        $state = $this->input('state');

        return is_string($state) && $state !== '' ? $state : null;
    }

    public function before(): ?string
    {
        $before = $this->input('before');

        return is_string($before) && $before !== '' ? $before : null;
    }
}
