<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Adres\AddressVerifier;
use App\Domains\Adres\VerifiedAddress;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\CustomerRules;
use App\Domains\Klanten\VatChecker;
use App\Domains\Klanten\VatCheckResult;
use App\Domains\Klanten\VatNumber;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The customer fields shared by creating and changing a customer. Input is normalised first (e-mail lower case,
 * KvK and VAT number without spaces, dots and dashes), so the rules and the database see one form.
 */
abstract class CustomerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (['email', 'kvk_number', 'vat_number'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $merge[$field] = CustomerRules::normalized($field, $value);
            }
        }
        $this->merge($merge);
    }

    /**
     * @param  string|null  $storedAddress  the address as it is stored now, null for a new customer
     * @return array<string, list<mixed>>
     */
    protected function customerRules(?string $ignoreId, ?string $storedAddress): array
    {
        $rules = app(CustomerRules::class)->for($ignoreId);
        $rules['address'][] = new VerifiedAddress(app(AddressVerifier::class), $storedAddress, fn (): bool => $this->foreignVatAllowsAddress());

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return app(CustomerRules::class)->messages();
    }

    /**
     * A business customer with a valid foreign VAT number (checked with VIES now) may have a foreign address.
     */
    private function foreignVatAllowsAddress(): bool
    {
        $number = $this->input('vat_number');
        if ($this->input('customer_group') !== Customer::BUSINESS || ! is_string($number) || $number === '' || str_starts_with($number, 'NL') || ! VatNumber::isValid($number)) {
            return false;
        }

        return app(VatChecker::class)->check($number)->status === VatCheckResult::VALID;
    }

    /**
     * The validated customer fields as columns, empty text as null.
     *
     * @return array{name: string, email: string|null, phone: string|null, address: string|null, customer_group: string, company_name: string|null, kvk_number: string|null, vat_number: string|null, payment_days: int|null, document_language: string, quote_kind?: string}
     */
    public function customerFields(): array
    {
        $paymentDays = $this->input('payment_days');

        return [
            'name' => (string) preg_replace('/\s+/u', ' ', $this->string('name')->trim()->toString()),
            'email' => $this->optional('email'),
            'phone' => $this->optional('phone'),
            'address' => $this->optional('address'),
            'customer_group' => $this->string('customer_group')->toString(),
            'company_name' => $this->optional('company_name'),
            'kvk_number' => $this->optional('kvk_number'),
            'vat_number' => $this->optional('vat_number'),
            'payment_days' => $paymentDays === null || $paymentDays === '' ? null : $this->integer('payment_days'),
            'document_language' => $this->string('document_language')->toString(),
            ...($this->filled('quote_kind') ? ['quote_kind' => $this->string('quote_kind')->toString()] : []),
        ];
    }

    private function optional(string $field): ?string
    {
        $value = str_replace("\r", '', $this->string($field)->trim()->toString());

        return $value === '' ? null : $value;
    }
}
