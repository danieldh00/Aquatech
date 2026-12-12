<?php

namespace App\Domains\AiConnector\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The decision on the consent screen: allow or deny.
 */
final class DecideConsentRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['decision' => ['required', 'string', 'in:allow,deny']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['decision' => 'keuze'];
    }

    public function allows(): bool
    {
        return $this->string('decision')->toString() === 'allow';
    }
}
