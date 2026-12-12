<?php

namespace App\Domains\AiConnector\Http;

/**
 * POST /api/oauth/token: authorization code or refresh token, as form or JSON.
 */
final class TokenRequest extends OAuthFormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $text = ['sometimes', 'string', 'max:4000'];

        return [
            'grant_type' => ['required', 'string', 'max:40'],
            'client_id' => $text,
            'code' => $text,
            'redirect_uri' => $text,
            'code_verifier' => $text,
            'refresh_token' => $text,
            'resource' => $text,
        ];
    }
}
