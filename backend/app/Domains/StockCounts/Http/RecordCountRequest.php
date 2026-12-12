<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\Stock\Quantity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * One counted quantity: 0 or more, a client key that makes the input idempotent and optionally the moment of
 * counting (an offline queue sends it later).
 */
final class RecordCountRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'quantity' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:1000000'],
            'client_id' => ['required', 'string', 'min:8', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'counted_at' => ['nullable', 'date'],
        ];
    }

    /** In ten-thousandths. */
    public function quantity(): int
    {
        return Quantity::parse($this->string('quantity')->toString());
    }

    public function clientId(): string
    {
        return $this->string('client_id')->toString();
    }

    public function countedAt(): ?CarbonImmutable
    {
        return $this->filled('counted_at') ? CarbonImmutable::parse($this->string('counted_at')->toString()) : null;
    }
}
