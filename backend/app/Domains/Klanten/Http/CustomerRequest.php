<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\KlantenText;
use App\Domains\Klanten\VatNumber;
use App\Support\Tenancy\Tenancy;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The customer fields shared by creating and changing a customer. Input is normalised first (e-mail lower case,
 * KvK and VAT number without spaces, dots and dashes), so the rules and the database see one form.
 */
abstract class CustomerRequest extends FormRequest
{
    private const string PHONE = '/^\+?[0-9 ().\/-]{6,25}$/';

    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (['email' => 'lower', 'kvk_number' => 'digits', 'vat_number' => 'vat'] as $field => $how) {
            $value = $this->input($field);
            if (! is_string($value)) {
                continue;
            }
            $merge[$field] = match ($how) {
                'lower' => mb_strtolower(trim($value)),
                'digits' => (string) preg_replace('/[\s.\-]/u', '', $value),
                default => VatNumber::normalize($value),
            };
        }
        $this->merge($merge);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function customerRules(?string $ignoreId): array
    {
        $unique = Rule::unique('customers', 'email')->where('tenant_id', app(Tenancy::class)->id());
        if ($ignoreId !== null) {
            $unique = $unique->ignore($ignoreId);
        }

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:200', $unique],
            'phone' => ['nullable', 'string', 'regex:'.self::PHONE],
            'address' => ['nullable', 'string', 'max:400'],
            'customer_group' => ['required', 'string', Rule::in(Customer::GROUPS)],
            'company_name' => ['nullable', 'string', 'max:120', 'required_if:customer_group,'.Customer::BUSINESS],
            'kvk_number' => ['nullable', 'string', 'regex:/^\d{8}$/'],
            'vat_number' => ['nullable', 'string', static function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && $value !== '' && ! VatNumber::isValid($value)) {
                    $fail(KlantenText::get('vat_invalid'));
                }
            }],
            'payment_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'document_language' => ['required', 'string', Rule::in(Customer::LANGUAGES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => KlantenText::get('email_taken'),
            'phone.regex' => KlantenText::get('phone_invalid'),
            'kvk_number.regex' => KlantenText::get('kvk_invalid'),
            'company_name.required_if' => KlantenText::get('company_required'),
        ];
    }

    /**
     * The validated customer fields as columns, empty text as null.
     *
     * @return array{name: string, email: string|null, phone: string|null, address: string|null, customer_group: string, company_name: string|null, kvk_number: string|null, vat_number: string|null, payment_days: int|null, document_language: string}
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
        ];
    }

    private function optional(string $field): ?string
    {
        $value = str_replace("\r", '', $this->string($field)->trim()->toString());

        return $value === '' ? null : $value;
    }
}
