<?php

namespace App\Domains\Stock\Http;

use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockText;
use Illuminate\Foundation\Http\FormRequest;

/**
 * How many pieces of a composed product to make (`samenstellen`) or take apart (`uit_elkaar`); whole pieces only. Part
 * of Voorraad bewerken, like a receipt: nothing is written off, parts only become a product (Melding: TAK-0373).
 */
final class StoreAssemblyRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', 'in:samenstellen,uit_elkaar'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'note' => ['nullable', 'string', 'max:200'],
            // Key of one filled-in form: the same key again books nothing (Melding: TAK-0389).
            'client_id' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['quantity.*' => StockText::get('assemble_quantity')];
    }

    /** In ten-thousandths; negative to take apart. */
    public function quantity(): int
    {
        $quantity = $this->integer('quantity') * Quantity::SCALE;

        return $this->string('action')->toString() === 'uit_elkaar' ? -$quantity : $quantity;
    }

    public function note(): string
    {
        return $this->string('note')->trim()->toString();
    }

    public function clientId(): ?string
    {
        return $this->filled('client_id') ? $this->string('client_id')->lower()->toString() : null;
    }
}
