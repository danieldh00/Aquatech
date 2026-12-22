<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Invoices\InvoiceMath;
use App\Domains\WorkOrders\WorkLog;
use App\Domains\WorkOrders\WorkOrderData;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Used material: an article (id or code) or a free description, a quantity in hundredths (negative = returned),
 * the date. The reservation follows; the nacalculatie books it off (ADR 0170). A price of its own (excl. VAT) only from
 * whoever sees project amounts.
 *
 * @phpstan-import-type MaterialInput from WorkLog
 */
final class MaterialRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'used_on' => ['required', 'date_format:Y-m-d'],
            'article_id' => ['nullable', 'uuid'],
            'code' => ['nullable', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:300'],
            'unit' => ['nullable', 'string', 'max:20'],
            'quantity_hundredths' => ['required', 'integer', 'min:-10000000', 'max:10000000', 'not_in:0'],
            'unit_price_cents' => ['nullable', 'integer', 'min:0', 'max:'.WorkOrderData::MAX_PRICE_CENTS],
            'vat_rate' => ['nullable', 'integer', Rule::in(InvoiceMath::VAT_RATES)],
            'note' => ['nullable', 'string', 'max:500'],
            'client_id' => ['nullable', 'string', 'max:64'],
            'user_id' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return MaterialInput
     */
    public function materialInput(): array
    {
        $prices = $this->has('unit_price_cents') && $this->user() instanceof User && $this->user()->hasRight(WorkOrderRequest::PRICES) ? [
            'unit_price_cents' => $this->filled('unit_price_cents') ? $this->integer('unit_price_cents') : null,
            'vat_rate' => $this->filled('vat_rate') ? $this->integer('vat_rate') : null,
        ] : [];

        return [
            ...$prices,
            'used_on' => $this->string('used_on')->toString(),
            'article_id' => self::orNull($this->input('article_id')),
            'code' => $this->string('code')->trim()->toString(),
            'description' => $this->string('description')->trim()->toString(),
            'unit' => $this->string('unit')->trim()->toString(),
            'quantity_hundredths' => $this->integer('quantity_hundredths'),
            'note' => $this->string('note')->toString(),
            'client_id' => self::orNull($this->input('client_id')),
            'user_id' => self::orNull($this->input('user_id')),
        ];
    }

    private static function orNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
