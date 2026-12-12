<?php

namespace App\Domains\Invoices\Visma\Http;

use App\Domains\Invoices\Visma\VismaSettings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The own app registration at Visma: client id, sandbox or production, an own redirect URI (empty = from the public
 * address of the app) and a new client secret (empty = keep) or clearing it.
 */
final class VismaAppRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'client_id' => ['required', 'string', 'max:120', 'regex:/^[\w.:-]+$/'],
            'environment' => ['required', 'in:sandbox,production'],
            'redirect_uri' => ['nullable', 'string', 'max:300', static function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && trim($value) !== '' && VismaSettings::cleanRedirect($value) === '') {
                    $fail('De redirect URI moet met https beginnen en op '.VismaSettings::CALLBACK_PATH.' eindigen. Laat hem leeg om het openbare adres van de app te gebruiken.');
                }
            }],
            'client_secret' => ['nullable', 'string', 'min:8', 'max:500'],
            'clear_secret' => ['nullable', 'boolean'],
        ];
    }
}
