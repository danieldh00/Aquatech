<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\KlantenText;
use App\Domains\Klanten\VatNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The VAT number to look up for the customer form.
 */
final class LookupVatRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $value = $this->input('vat_number');
        if (is_string($value)) {
            $this->merge(['vat_number' => VatNumber::normalize($value)]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'vat_number' => ['required', 'string', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! VatNumber::isValid($value)) {
                    $fail(KlantenText::get('vat_invalid'));
                }
            }],
        ];
    }

    public function vatNumber(): string
    {
        return $this->string('vat_number')->toString();
    }
}
