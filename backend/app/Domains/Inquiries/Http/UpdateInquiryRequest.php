<?php

namespace App\Domains\Inquiries\Http;

use App\Domains\Inquiries\Inquiry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What staff change on an aanvraag; only the fields that are sent. `note_loaded` is the note as the screen loaded it. */
final class UpdateInquiryRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'required', 'string', Rule::in(array_keys(Inquiry::STATUSES))],
            'assigned_to' => ['sometimes', 'nullable', 'uuid'],
            'customer_id' => ['sometimes', 'nullable', 'uuid'],
            'note' => ['sometimes', 'nullable', 'string', 'max:4000', 'not_regex:/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/'],
            'note_loaded' => ['present_with:note', 'nullable', 'string', 'max:4000'],
        ];
    }

    /**
     * @return array{status?: string, assigned_to?: ?string, customer_id?: ?string, note?: string, note_loaded?: string}
     */
    public function fields(): array
    {
        $fields = [];
        if ($this->has('status')) {
            $fields['status'] = $this->string('status')->toString();
        }
        foreach (['assigned_to', 'customer_id'] as $key) {
            if ($this->has($key)) {
                $value = $this->string($key)->toString();
                $fields[$key] = $value === '' ? null : $value;
            }
        }
        foreach (['note', 'note_loaded'] as $key) {
            if ($this->has($key)) {
                $fields[$key] = trim(str_replace("\r", '', $this->string($key)->toString()));
            }
        }

        return $fields;
    }
}
