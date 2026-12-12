<?php

namespace App\Domains\WorkOrders\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Changing a photo: kind, caption and whether the customer sees it (only what is given).
 */
final class PhotoUpdateRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'kind' => ['sometimes', 'string', 'in:voor,tijdens,oplevering'],
            'caption' => ['sometimes', 'nullable', 'string', 'max:300'],
            'customer_visible' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array{kind?: string, caption?: string, customer_visible?: bool}
     */
    public function details(): array
    {
        $details = [];
        if ($this->has('kind')) {
            $details['kind'] = $this->string('kind')->toString();
        }
        if ($this->has('caption')) {
            $details['caption'] = $this->string('caption')->toString();
        }
        if ($this->has('customer_visible')) {
            $details['customer_visible'] = $this->boolean('customer_visible');
        }

        return $details;
    }
}
