<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\KlantenText;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A webshop guest without customer card is found by e-mail address (Melding: TAK-0334). Erasing also needs the address
 * typed again (`confirm`) and the password of the administrator.
 */
final class GuestPrivacyRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = ['email' => ['required', 'string', 'email', 'max:254']];
        if ($this->isMethod('POST')) {
            $rules['confirm'] = ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || mb_strtolower(trim($value)) !== $this->email()) {
                    $fail(KlantenText::get('erase_guest_confirm_wrong'));
                }
            }];
            $rules['password'] = ['required', 'string', 'max:200'];
        }

        return $rules;
    }

    /** The address, lower case. */
    public function email(): string
    {
        return mb_strtolower(trim($this->string('email')->toString()));
    }
}
