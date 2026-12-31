<?php

namespace App\Domains\Inquiries\Http;

use App\Domains\Inquiries\Inquiry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A reply to a customer and what the aanvraag is afterwards: waiting for the customer, or closed. */
final class ReplyInquiryRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:10000', 'not_regex:/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/'],
            'status' => ['required', 'string', Rule::in(['wacht_op_klant', Inquiry::CLOSED])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['message' => 'antwoord'];
    }

    public function message(): string
    {
        return trim(str_replace("\r", '', $this->string('message')->toString()));
    }
}
