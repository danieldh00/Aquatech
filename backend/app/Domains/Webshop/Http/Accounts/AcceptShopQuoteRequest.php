<?php

namespace App\Domains\Webshop\Http\Accounts;

use Illuminate\Foundation\Http\FormRequest;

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

    /** A trimmed optional text, or null when empty. */
    public function text(string $key): ?string
    {
        $value = trim((string) preg_replace('/[ \t]+/u', ' ', $this->string($key, '')->toString()));

        return $value === '' ? null : $value;
    }
}
