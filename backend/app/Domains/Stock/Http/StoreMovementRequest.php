<?php

namespace App\Domains\Stock\Http;

use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockMovement;
use App\Domains\Stock\StockText;
use App\Domains\Team\SensitiveData;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A movement booked by hand: receipt (quantity > 0, optionally with the purchase price per unit), correction
 * (+ or −, with a reason) or count (the counted quantity, 0 or more).
 */
final class StoreMovementRequest extends FormRequest
{
    /** Booking a receipt is part of Bewerken; a correction, write-off or count takes the extra action (Melding: TAK-0350). */
    public function authorize(): bool
    {
        $user = $this->user();

        return $this->input('kind') === StockMovement::RECEIPT || ($user instanceof User && $user->hasRight('voorraad.correctie'));
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in(StockMovement::MANUAL)],
            'quantity' => ['required', 'numeric', 'decimal:0,4', 'min:-1000000', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:300'],
            // Key of one filled-in form: the same key again books nothing (Melding: TAK-0389).
            'client_id' => ['nullable', 'uuid'],
            'unit_cost_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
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
                $quantity = $this->quantity();
                $problem = match ($this->kind()) {
                    StockMovement::RECEIPT => $quantity > 0 ? null : 'receipt_positive',
                    StockMovement::CORRECTION => $quantity !== 0 ? null : 'correction_nonzero',
                    default => $quantity >= 0 ? null : 'count_not_negative',
                };
                if ($problem !== null) {
                    $validator->errors()->add('quantity', StockText::get($problem));
                }
                if ($this->kind() === StockMovement::CORRECTION && mb_strlen($this->note()) < 3) {
                    $validator->errors()->add('note', StockText::get('correction_reason'));
                }
                if ($this->kind() !== StockMovement::RECEIPT && $this->unitCost() !== null) {
                    $validator->errors()->add('unit_cost_cents', StockText::get('unit_cost_receipt_only'));
                }
            },
        ];
    }

    public function kind(): string
    {
        return $this->string('kind')->toString();
    }

    /** In ten-thousandths. */
    public function quantity(): int
    {
        return Quantity::parse($this->string('quantity')->toString());
    }

    public function note(): string
    {
        return $this->string('note')->trim()->toString();
    }

    /** Null (the known price of the article) for a user without the right for cost prices. */
    public function unitCost(): ?int
    {
        return $this->filled('unit_cost_cents') && ! SensitiveData::hides(SensitiveData::PURCHASE, $this->user()) ? $this->integer('unit_cost_cents') : null;
    }

    public function clientId(): ?string
    {
        return $this->filled('client_id') ? $this->string('client_id')->lower()->toString() : null;
    }
}
