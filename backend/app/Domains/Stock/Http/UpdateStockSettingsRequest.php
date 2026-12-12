<?php

namespace App\Domains\Stock\Http;

use App\Domains\Stock\Quantity;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Minimum, "order up to" (empty = twice the minimum) and location of the stock of an article.
 */
final class UpdateStockSettingsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'min_qty' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:1000000'],
            'reorder_qty' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:1000000'],
            'location' => ['nullable', 'string', 'max:60'],
        ];
    }

    public function minimum(): int
    {
        return Quantity::parse($this->string('min_qty')->toString());
    }

    public function reorder(): ?int
    {
        $value = $this->string('reorder_qty')->trim()->toString();

        return $value === '' ? null : Quantity::parse($value);
    }

    public function location(): string
    {
        return $this->string('location')->trim()->toString();
    }
}
