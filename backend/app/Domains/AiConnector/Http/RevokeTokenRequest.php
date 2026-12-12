<?php

namespace App\Domains\AiConnector\Http;

/**
 * POST /api/oauth/revoke (RFC 7009).
 */
final class RevokeTokenRequest extends OAuthFormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'client_id' => ['sometimes', 'string', 'max:4000'],
            'token' => ['required', 'string', 'max:4000'],
            'token_type_hint' => ['sometimes', 'string', 'max:40'],
        ];
    }
}
