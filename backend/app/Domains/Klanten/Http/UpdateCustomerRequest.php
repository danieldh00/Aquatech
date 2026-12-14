<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\KlantenText;
use Closure;

/**
 * Input for changing a customer: all fields of the card at once (PUT). The price-sensitive fields (group, wholesale)
 * are always sent; the controller refuses a change of them without the right `beheer`.
 */
final class UpdateCustomerRequest extends CustomerRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $customer = $this->route('customer');

        return [
            ...$this->customerRules($customer instanceof Customer ? $customer->id : null, $customer instanceof Customer ? $customer->address : null),
            'wholesale' => ['required', 'boolean', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->boolean('wholesale') && $this->input('customer_group') !== Customer::BUSINESS) {
                    $fail(KlantenText::get('wholesale_business_only'));
                }
            }],
            'wholesale_discount_bp' => ['required', 'integer', 'min:0', 'max:'.Customer::MAX_WHOLESALE_DISCOUNT_BP],
            'reminders_off' => ['required', 'boolean'],
            'auto_invoice' => ['sometimes', 'boolean'],
            // Answers an open business request from the webshop: approve makes the customer business, reject keeps it private.
            'business_decision' => ['sometimes', 'nullable', 'in:approve,reject'],
        ];
    }

    /** `approve`, `reject` or null: the answer to the open business request of the customer. */
    public function businessDecision(): ?string
    {
        $decision = $this->input('business_decision');

        return $decision === 'approve' || $decision === 'reject' ? $decision : null;
    }

    public function wholesale(): bool
    {
        return $this->boolean('wholesale');
    }

    public function wholesaleDiscount(): int
    {
        // Only a wholesale customer has a fixed discount.
        return $this->wholesale() ? $this->integer('wholesale_discount_bp') : 0;
    }

    /** Whether orders of this customer are invoiced and mailed automatically; unchanged when the field is not sent. */
    public function autoInvoice(?bool $current): bool
    {
        return $this->has('auto_invoice') ? $this->boolean('auto_invoice') : ($current ?? true);
    }

    public function remindersOff(): bool
    {
        return $this->boolean('reminders_off');
    }
}
