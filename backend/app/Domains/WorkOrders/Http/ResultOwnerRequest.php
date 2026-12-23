<?php

namespace App\Domains\WorkOrders\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The employee who counts as the owner in "Resultaat per project" (Melding: TAK-0403); null for nobody.
 */
final class ResultOwnerRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['user_id' => ['present', 'nullable', 'uuid']];
    }

    public function userId(): ?string
    {
        return $this->filled('user_id') ? $this->string('user_id')->toString() : null;
    }
}
