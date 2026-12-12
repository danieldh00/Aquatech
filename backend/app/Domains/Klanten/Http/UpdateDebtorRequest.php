<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\KlantenText;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Input for changing a debtor. The number and the source never change.
 */
final class UpdateDebtorRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        if (is_string($email)) {
            $this->merge(['email' => mb_strtolower(trim($email))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'contact' => ['nullable', 'string', 'max:200'],
            'address' => ['nullable', 'string', 'max:400'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:200'],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9 ().\/-]{6,25}$/'],
            'vat_number' => ['nullable', 'string', 'max:30'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['phone.regex' => KlantenText::get('phone_invalid')];
    }

    /**
     * @return array{name: string, contact: string|null, address: string|null, email: string|null, phone: string|null, vat_number: string|null}
     */
    public function debtorFields(): array
    {
        return [
            'name' => $this->string('name')->trim()->toString(),
            'contact' => $this->optional('contact'),
            'address' => $this->optional('address'),
            'email' => $this->optional('email'),
            'phone' => $this->optional('phone'),
            'vat_number' => $this->optional('vat_number'),
        ];
    }

    private function optional(string $field): ?string
    {
        $value = str_replace("\r", '', $this->string($field)->trim()->toString());

        return $value === '' ? null : $value;
    }
}
