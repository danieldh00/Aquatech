<?php

namespace App\Domains\WorkOrders\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Mailing the appointment: one to five addresses (comma, semicolon or space between them), optionally an own subject
 * and text.
 */
final class SendAppointmentRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'to' => ['required', 'string', 'max:1000'],
            'subject' => ['nullable', 'string', 'max:300'],
            'message' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('to')) {
                return;
            }
            $list = $this->recipients();
            $valid = $list !== [] && count($list) <= 5;
            foreach ($list as $address) {
                $valid = $valid && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
            }
            if (! $valid) {
                $validator->errors()->add('to', 'Vul een tot vijf geldige e-mailadressen in.');
            }
        }];
    }

    /**
     * @return list<string>
     */
    public function recipients(): array
    {
        return preg_split('/[,;\s]+/', $this->string('to')->toString(), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    public function optionalText(string $field): ?string
    {
        $value = $this->input($field);

        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
