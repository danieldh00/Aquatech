<?php

namespace App\Domains\ServiceRequests\Http;

use App\Domains\ServiceRequests\ServiceRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Staff on a melding: status (not `ingepland`, that follows from the work order), answer to the customer, internal note.
 */
final class UpdateServiceRequestRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', Rule::in(ServiceRequest::STAFF_STATUSES)],
            'reply' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'note' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ];
    }

    /**
     * @return array{status?: string, reply?: string, note?: string}
     */
    public function fields(): array
    {
        $fields = [];
        if ($this->has('status')) {
            $fields['status'] = $this->string('status')->toString();
        }
        foreach (['reply', 'note'] as $key) {
            if ($this->has($key)) {
                $fields[$key] = trim(str_replace("\r", '', $this->string($key)->toString()));
            }
        }

        return $fields;
    }
}
