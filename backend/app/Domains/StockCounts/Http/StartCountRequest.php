<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\StockCounts\CountText;
use App\Domains\StockCounts\StockCount;
use App\Domains\StockCounts\StockCounts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Start a count: kind, reference date (not in the future), locations (only for an interim count) and the recount
 * threshold (amount in cents and percentage).
 */
final class StartCountRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in([StockCount::YEAR, StockCount::INTERIM])],
            'reference_date' => ['required', 'date_format:Y-m-d'],
            'locations' => ['nullable', 'array', 'max:'.StockCounts::MAX_LOCATIONS],
            // An empty text is the choice "Zonder locatie"; the framework turns it into null.
            'locations.*' => ['nullable', 'string', 'max:60'],
            'categories' => ['nullable', 'array', 'max:50'],
            'categories.*' => ['uuid', 'distinct', Rule::exists('item_categories', 'id')],
            'supplier' => ['nullable', 'uuid', Rule::exists('suppliers', 'id')],
            'threshold_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'threshold_pct' => ['nullable', 'integer', 'min:0', 'max:100'],
            'note' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                if ($this->referenceDate()->greaterThan(CarbonImmutable::now('Europe/Amsterdam')->startOfDay())) {
                    $validator->errors()->add('reference_date', CountText::get('future'));
                }
                if ($this->kind() === StockCount::YEAR && $this->locations() !== []) {
                    $validator->errors()->add('locations', CountText::get('year_all_locations'));
                }
                if ($this->kind() === StockCount::YEAR && ($this->categoryIds() !== [] || $this->supplierId() !== null)) {
                    $validator->errors()->add('categories', CountText::get('year_all_articles'));
                }
            },
        ];
    }

    public function kind(): string
    {
        return $this->string('kind')->toString();
    }

    public function referenceDate(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $this->string('reference_date')->toString(), 'Europe/Amsterdam') ?: CarbonImmutable::now('Europe/Amsterdam')->startOfDay();
    }

    /**
     * @return list<string>
     */
    public function locations(): array
    {
        $locations = [];
        foreach ((array) $this->input('locations', []) as $location) {
            if ($location === null || is_string($location)) {
                $locations[] = trim((string) $location);
            }
        }

        return array_values(array_unique($locations));
    }

    /**
     * @return list<string>
     */
    public function categoryIds(): array
    {
        return array_values(array_filter((array) $this->input('categories', []), is_string(...)));
    }

    public function supplierId(): ?string
    {
        $supplier = $this->input('supplier');

        return is_string($supplier) && $supplier !== '' ? $supplier : null;
    }

    public function thresholdCents(): int
    {
        return $this->filled('threshold_cents') ? $this->integer('threshold_cents') : 5000;
    }

    public function thresholdPct(): int
    {
        return $this->filled('threshold_pct') ? $this->integer('threshold_pct') : 10;
    }

    public function note(): string
    {
        return $this->string('note')->trim()->toString();
    }
}
