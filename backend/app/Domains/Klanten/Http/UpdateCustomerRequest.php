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
        ];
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

    public function remindersOff(): bool
    {
        return $this->boolean('reminders_off');
    }
}
