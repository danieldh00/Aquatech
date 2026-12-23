<?php

namespace App\Domains\Monitoring\Http;

use App\Domains\Monitoring\MonitorIncident;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** Filter and cursor of the history: state, `before` (`next` of the previous page: moment and id) and the page size. */
final class ListIncidentsRequest extends FormRequest
{
    private const string CURSOR = '/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z_[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/';

    /**
     * @return array<string, list<string|Closure>>
     */
    public function rules(): array
    {
        return [
            'state' => ['sometimes', 'nullable', 'in:'.MonitorIncident::OPEN.','.MonitorIncident::RESOLVED],
            'before' => ['sometimes', 'nullable', 'string', 'bail', 'regex:'.self::CURSOR, static function (string $attribute, mixed $value, Closure $fail): void {
                // The pattern checks the shape only; month 13 has the right shape too.
                if (! is_string($value) || date_create_immutable(explode('_', $value, 2)[0]) === false) {
                    $fail(__('validation.date', ['attribute' => $attribute]));
                }
            }],
            'limit' => ['sometimes', 'integer', 'between:1,500'],
        ];
    }

    public function state(): ?string
    {
        $state = $this->input('state');

        return is_string($state) && $state !== '' ? $state : null;
    }

    /**
     * @return array{at: CarbonImmutable, id: string}|null
     */
    public function before(): ?array
    {
        $before = $this->input('before');
        if (! is_string($before) || $before === '') {
            return null;
        }
        [$at, $id] = explode('_', $before, 2);

        return ['at' => CarbonImmutable::parse($at), 'id' => $id];
    }
}
