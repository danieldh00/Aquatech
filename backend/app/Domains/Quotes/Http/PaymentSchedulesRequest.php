<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Instalments\PaymentSchedules;
use App\Domains\Quotes\QuoteText;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** The payment schedules and own moments as Beheer > Betaalschema's sends them: always the whole list. */
final class PaymentSchedulesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'moments' => ['present', 'array', 'max:'.PaymentSchedules::MAX_MOMENTS],
            'moments.*' => ['array:key,name'],
            'moments.*.key' => ['required', 'string', 'distinct', PaymentPlanRules::KEY],
            'moments.*.name' => ['required', 'string', 'max:80'],
            'schedules' => ['present', 'array', 'max:'.PaymentSchedules::MAX_SCHEDULES],
            'schedules.*' => ['array:key,name,rows'],
            'schedules.*.key' => ['required', 'string', 'distinct', PaymentPlanRules::KEY],
            'schedules.*.name' => ['required', 'string', 'max:80'],
            ...PaymentPlanRules::rows('schedules.*.rows', 'required'),
            'defaults' => ['required', 'array:handel,installatie'],
            'defaults.handel' => ['nullable', 'string', 'max:40'],
            'defaults.installatie' => ['nullable', 'string', 'max:40'],
            'material_days' => ['required', 'integer:strict', 'min:0', 'max:'.PaymentSchedules::MAX_DAYS],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $own = array_column($this->array('moments'), 'key');
            foreach ($this->array('schedules') as $index => $schedule) {
                $rows = PaymentSchedules::rows(is_array($schedule) ? $schedule['rows'] ?? null : null);
                foreach ($rows as $row) {
                    if (! isset(PaymentSchedules::MOMENTS[$row['moment']]) && ! in_array($row['moment'], $own, true)) {
                        $validator->errors()->add("schedules.{$index}.rows", 'Een termijn gebruikt een betaalmoment dat niet (meer) bestaat.');
                    }
                }
                if (PaymentSchedules::sum($rows) !== Money::WHOLE_BP || array_any($rows, static fn (array $row): bool => $row['pct_bp'] < 1)) {
                    $validator->errors()->add("schedules.{$index}.rows", QuoteText::get('instalments_total'));
                }
            }
        }];
    }
}
