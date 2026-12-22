<?php

namespace App\Domains\Klanten;

use App\Support\Tenancy\Tenancy;
use Closure;
use Illuminate\Validation\Rule;

/**
 * The validation rules of the customer fields, shared by the form requests and the Excel import so a customer is
 * valid in exactly one way. The address check against the BAG is not in here: forms add it (VerifiedAddress), the
 * import writes the BAG's own text.
 */
final class CustomerRules
{
    private const string PHONE = '/^\+?[0-9 ().\/-]{6,25}$/';

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * @return array<string, list<mixed>>
     */
    public function for(?string $ignoreId): array
    {
        $unique = Rule::unique('customers', 'email')->where('tenant_id', $this->tenancy->id());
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
            // What a new quote starts with (Melding: TAK-0360); absent = unchanged.
            'quote_kind' => ['sometimes', 'required', 'string', Rule::in(Customer::QUOTE_KINDS)],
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
     * One input value as the rules and the database want it: e-mail in lower case, KvK and VAT number without
     * spaces, dots and dashes.
     */
    public static function normalized(string $field, string $value): string
    {
        return match ($field) {
            'email' => mb_strtolower(trim($value)),
            'kvk_number' => (string) preg_replace('/[\s.\-]/u', '', $value),
            'vat_number' => VatNumber::normalize($value),
            default => $value,
        };
    }
}
