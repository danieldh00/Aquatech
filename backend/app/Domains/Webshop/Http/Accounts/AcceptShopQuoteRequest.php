<?php

namespace App\Domains\Webshop\Http\Accounts;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * "Akkoord, bestellen" in Mijn account > Offertes (TAK-0044): the version the customer saw, the confirmation of the terms and
 * optionally another delivery address and a project name or note for this order.
 */
final class AcceptShopQuoteRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'string', 'max:64'],
            'terms' => ['required', 'accepted'],
            'delivery_address' => ['nullable', 'string', 'max:400'],
            'project_note' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * Another delivery address must be written as the order needs it: street and number on the first line, a Dutch postcode
     * and city on the second (the same lines the quote address parser reads), otherwise the order gets an incomplete address.
     *
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! self::addressReadable($this->text('delivery_address'))) {
                    $validator->errors()->add('delivery_address', 'Vul het adres in met op de eerste regel straat en huisnummer en op de tweede regel postcode en plaats.');
                }
            },
        ];
    }

    /**
     * Whether another delivery address can be read: none, or street and number on the first line and a Dutch postcode and
     * city on the second. Shared with the shop form in Laravel (Melding: TAK-0176).
     */
    public static function addressReadable(?string $address): bool
    {
        if ($address === null) {
            return true;
        }
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $address) ?: []), static fn (string $line): bool => $line !== ''));

        return count($lines) >= 2 && preg_match('/^\d{4}\s?[A-Za-z]{2}\s+\S.*$/u', $lines[1]) === 1;
    }

    /** A text trimmed as text() does, or null when empty. Shared with the shop form in Laravel (Melding: TAK-0176). */
    public static function clean(string $value): ?string
    {
        $value = trim((string) preg_replace('/[ \t]+/u', ' ', $value));

        return $value === '' ? null : $value;
    }

    /** A trimmed optional text, or null when empty. */
    public function text(string $key): ?string
    {
        $value = trim((string) preg_replace('/[ \t]+/u', ' ', $this->string($key, '')->toString()));

        return $value === '' ? null : $value;
    }
}
