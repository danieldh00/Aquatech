<?php

namespace App\Domains\Webshop\Http\Contact;

use App\Domains\Webshop\Contact\ContactSubjects;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The fields of the contact form (ADR 0124). Name, e-mail, subject and message are required; phone and order number
 * are optional. Single-line fields may not contain line breaks or other control
 * characters (they go into the mail header area); the message may contain only line breaks and tabs.
 */
final class ContactRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $oneLine = 'regex:/^[^\x00-\x1F\x7F]*$/D';

        return [
            'name' => ['required', 'string', 'max:120', $oneLine],
            'email' => ['required', 'string', 'email', 'max:254', $oneLine],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40', $oneLine],
            'order_number' => ['sometimes', 'nullable', 'string', 'max:40', $oneLine],
            'subject' => ['required', 'string', Rule::in(array_keys(ContactSubjects::ALL))],
            'message' => ['required', 'string', 'min:10', 'max:4000', 'not_regex:/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/'],
        ];
    }

    /**
     * @return array{name: string, email: string, phone: ?string, order_number: ?string, subject: string, message: string}
     */
    public function contact(): array
    {
        $optional = fn (string $field): ?string => trim((string) $this->string($field)) === '' ? null : trim((string) $this->string($field));

        return [
            'name' => trim((string) $this->string('name')),
            'email' => mb_strtolower(trim((string) $this->string('email'))),
            'phone' => $optional('phone'),
            'order_number' => $optional('order_number'),
            'subject' => (string) $this->string('subject'),
            'message' => trim((string) $this->string('message')),
        ];
    }
}
