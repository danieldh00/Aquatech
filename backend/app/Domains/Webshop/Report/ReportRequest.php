<?php

namespace App\Domains\Webshop\Report;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query of the sales report: the period (from and to inclusive, default this year until today, at most three years)
 * and the interval of the chart (empty = automatic).
 */
final class ReportRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'interval' => ['nullable', 'string', Rule::in(SalesReport::INTERVALS)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $validator->errors()->isEmpty()) {
                return;
            }
            if (CarbonImmutable::parse($this->from())->diffInDays(CarbonImmutable::parse($this->to())) >= SalesReport::MAX_DAYS) {
                $validator->errors()->add('to', 'Kies een periode van hoogstens drie jaar.');
            }
        });
    }

    public function from(): string
    {
        return $this->filled('from') ? $this->string('from')->toString() : now(SalesReport::TIME_ZONE)->startOfYear()->format('Y-m-d');
    }

    public function to(): string
    {
        return $this->filled('to') ? $this->string('to')->toString() : now(SalesReport::TIME_ZONE)->format('Y-m-d');
    }

    public function chartInterval(): ?string
    {
        return $this->filled('interval') ? $this->string('interval')->toString() : null;
    }
}
