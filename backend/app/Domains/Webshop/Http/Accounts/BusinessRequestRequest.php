<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Klanten\VatNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A signed-in private customer asks for a business account (ADR 0092): company name and KvK number, VAT number
 * optional, with the same rules as a business registration.
 */
final class BusinessRequestRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:160'],
            'kvk_number' => ['required', 'string', 'regex:/^\d{8}$/'],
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
        return ['kvk_number.required' => __('webshop.business_needs_kvk'), 'kvk_number.regex' => __('webshop.business_needs_kvk')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['company_name' => 'bedrijfsnaam', 'kvk_number' => 'KvK-nummer', 'vat_number' => 'btw-nummer'];
    }

    /**
     * @return array{company_name: string, kvk_number: string, vat_number: string|null}
     */
    public function business(): array
    {
        $vat = $this->filled('vat_number') ? VatNumber::normalize($this->string('vat_number')->value()) : '';

        return [
            'company_name' => $this->string('company_name')->trim()->value(),
            'kvk_number' => $this->string('kvk_number')->trim()->value(),
            'vat_number' => $vat === '' ? null : $vat,
        ];
    }
}
