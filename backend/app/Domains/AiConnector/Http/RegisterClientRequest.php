<?php

namespace App\Domains\AiConnector\Http;

use App\Domains\AiConnector\RedirectUris;

/**
 * POST /api/oauth/register: dynamic client registration (RFC 7591).
 */
final class RegisterClientRequest extends OAuthFormRequest
{
    protected string $errorCode = 'invalid_client_metadata';

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'redirect_uris' => ['required', 'array', 'list', 'min:1', 'max:3'],
            'redirect_uris.*' => ['required', 'string', 'max:'.RedirectUris::MAX_LENGTH],
            'grant_types' => ['sometimes', 'array', 'list', 'max:5'],
            'grant_types.*' => ['required', 'string', 'max:40'],
            'client_name' => ['sometimes', 'nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return list<string>
     */
    public function redirectUris(): array
    {
        return $this->strings('redirect_uris');
    }

    /**
     * @return list<string>
     */
    public function grantTypes(): array
    {
        return $this->has('grant_types') ? $this->strings('grant_types') : ['authorization_code'];
    }

    /** The name without control characters or angle brackets, at most 60 characters. */
    public function clientName(): string
    {
        return mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F<>]/u', '', $this->text('client_name'))), 0, 60);
    }

    /**
     * @return list<string>
     */
    private function strings(string $key): array
    {
        $value = $this->input($key);

        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }
}
