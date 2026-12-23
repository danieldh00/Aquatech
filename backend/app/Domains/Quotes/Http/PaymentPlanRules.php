<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Instalments\PaymentSchedules;
use Illuminate\Validation\Rule;

/** The rules of a list of instalments: on a quote and in a payment schedule (ADR 0176). */
final class PaymentPlanRules
{
    public const string KEY = 'regex:/^[a-z0-9_-]{1,40}$/';

    /**
     * @param  list<string>  $extra  fields next to those of a schedule
     * @return array<string, list<mixed>>
     */
    public static function rows(string $list, string $presence, array $extra = []): array
    {
        return [
            $list => [$presence, 'array', 'max:'.PaymentSchedules::MAX_ROWS],
            $list.'.*' => ['array:'.implode(',', ['pct_bp', 'moment', 'due_on', 'description', 'events', ...$extra])],
            $list.'.*.pct_bp' => ['required', 'integer:strict', 'min:0', 'max:10000'],
            $list.'.*.moment' => ['required', 'string', self::KEY],
            $list.'.*.due_on' => ['nullable', 'date_format:Y-m-d'],
            $list.'.*.description' => ['nullable', 'string', 'max:120'],
            $list.'.*.events' => ['nullable', 'array', 'max:'.count(PaymentSchedules::EVENTS)],
            $list.'.*.events.*' => ['array:type,days'],
            $list.'.*.events.*.type' => ['required', Rule::in(PaymentSchedules::EVENTS)],
            $list.'.*.events.*.days' => ['nullable', 'integer:strict', 'min:0', 'max:'.PaymentSchedules::MAX_DAYS],
        ];
    }
}
