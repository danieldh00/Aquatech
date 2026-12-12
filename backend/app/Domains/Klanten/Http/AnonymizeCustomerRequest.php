<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\KlantenText;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Erasing a customer needs the name of the customer typed again (so the wrong card is never erased) and the
 * password of the administrator.
 */
final class AnonymizeCustomerRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $customer = $this->route('customer');

        return [
            'confirm' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail) use ($customer): void {
                if ($customer instanceof Customer && (! is_string($value) || trim($value) !== $customer->name)) {
                    $fail(KlantenText::get('erase_confirm_wrong'));
                }
            }],
            'password' => ['required', 'string', 'max:200'],
        ];
    }
}
