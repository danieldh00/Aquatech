<?php

namespace App\Domains\Invoices\Http\Reminders;

use App\Domains\Invoices\Reminders\PaymentReminderSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Facturen > Instellingen > Betalingsherinneringen: per step on/off, days past the due date, subject and text, and
 * after how many days nothing is mailed automatically any more. The days must rise with at least a week in between.
 */
final class ReminderSettingsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'stop_after_days' => ['required', 'integer', 'min:8', 'max:'.PaymentReminderSettings::MAX_STOP_DAYS],
            'steps' => ['required', 'array', 'size:'.count(PaymentReminderSettings::STEPS)],
            'steps.*.key' => ['required', 'string', 'distinct', Rule::in(array_keys(PaymentReminderSettings::STEPS))],
            'steps.*.enabled' => ['required', 'boolean'],
            'steps.*.days' => ['required', 'integer', 'min:1', 'max:'.(PaymentReminderSettings::MAX_STOP_DAYS - 1)],
            'steps.*.subject' => ['nullable', 'string', 'max:200'],
            'steps.*.text' => ['nullable', 'string', 'max:4000'],
            'steps.*.installation_subject' => ['sometimes', 'nullable', 'string', 'max:200'],
            'steps.*.installation_text' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ];
    }

    /**
     * The days rise strictly (a week apart) and the stop lies after the last step: said here, never silently moved.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $steps = $this->input('steps');
            if (! is_array($steps) || $validator->errors()->isNotEmpty()) {
                return;
            }
            $previous = 0;
            foreach (array_keys(PaymentReminderSettings::STEPS) as $index => $key) {
                $step = collect($steps)->firstWhere('key', $key);
                $days = is_array($step) && is_int($step['days'] ?? null) ? $step['days'] : 0;
                if ($days < $previous + PaymentReminderSettings::MIN_STEP_GAP_DAYS) {
                    $validator->errors()->add('steps.'.$index.'.days', 'Elke stap komt minstens '.PaymentReminderSettings::MIN_STEP_GAP_DAYS.' dagen na de vorige.');

                    return;
                }
                $previous = $days;
            }
            if ((int) $this->integer('stop_after_days') <= $previous) {
                $validator->errors()->add('stop_after_days', 'Stoppen moet na de laatste stap liggen ('.$previous.' dagen).');
            }
        }];
    }
}
