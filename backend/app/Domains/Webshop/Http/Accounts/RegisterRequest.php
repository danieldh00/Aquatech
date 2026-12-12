<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Klanten\VatNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Registering in the shop (ADR 0048). A business registration gives a company name and KvK number (VAT number
 * optional); an administrator approves it later. The password follows the rules of ADR 0013.
 */
final class RegisterRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', Password::min(12)->max(72)->uncompromised(), 'confirmed'],
            'phone' => ['sometimes', 'nullable', 'string', 'regex:/^\+?[0-9 ().\/-]{6,25}$/'],
            'company_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'kvk_number' => ['required_with:company_name', 'nullable', 'string', 'regex:/^\d{8}$/'],
            'vat_number' => ['sometimes', 'nullable', 'string', 'max:20', static function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && ! VatNumber::isValid(VatNumber::normalize($value))) {
                    $fail(__('klanten.vat_invalid'));
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['kvk_number.required_with' => __('webshop.business_needs_kvk'), 'kvk_number.regex' => __('webshop.business_needs_kvk')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'naam', 'email' => 'e-mailadres', 'password' => 'wachtwoord', 'phone' => 'telefoon', 'company_name' => 'bedrijfsnaam', 'vat_number' => 'btw-nummer'];
    }

    /**
     * @return array{name: string, email: string, password: string, phone: string|null, company_name: string|null, kvk_number: string|null, vat_number: string|null}
     */
    public function account(): array
    {
        $company = $this->filled('company_name') ? $this->string('company_name')->trim()->value() : null;
        $vat = $this->filled('vat_number') ? VatNumber::normalize($this->string('vat_number')->value()) : null;

        return [
            'name' => $this->string('name')->trim()->value(),
            'email' => $this->string('email')->trim()->lower()->value(),
            'password' => $this->string('password')->value(),
            'phone' => $this->filled('phone') ? $this->string('phone')->trim()->value() : null,
            'company_name' => $company,
            'kvk_number' => $company !== null && $this->filled('kvk_number') ? $this->string('kvk_number')->trim()->value() : null,
            'vat_number' => $company !== null && $vat !== '' ? $vat : null,
        ];
    }
}
