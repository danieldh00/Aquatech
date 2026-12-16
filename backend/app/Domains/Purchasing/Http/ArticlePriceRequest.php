<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PriceListImport;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A purchase price typed on an article (TAK-0065): supplier, net price in cents, optional gross price and discount,
 * and the date it takes effect (empty = today).
 */
final class ArticlePriceRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $tenantId = app(Tenancy::class)->id();

        return [
            'supplier_id' => ['required', 'uuid', Rule::exists('suppliers', 'id')->where('tenant_id', $tenantId)],
            'cost_price_cents' => ['required', 'integer', 'min:1', 'max:100000000'],
            'gross_price_cents' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'discount_pct' => ['nullable', 'numeric', 'min:0', 'max:99.99', 'decimal:0,2'],
            'effective_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
        ];
    }

    public function effectiveOn(): string
    {
        $date = $this->input('effective_on');

        return is_string($date) && $date !== '' ? $date : PriceListImport::today();
    }

    public function grossCents(): ?int
    {
        return $this->filled('gross_price_cents') ? $this->integer('gross_price_cents') : null;
    }

    public function discountPct(): ?string
    {
        return $this->filled('discount_pct') ? number_format($this->float('discount_pct'), 2, '.', '') : null;
    }
}
