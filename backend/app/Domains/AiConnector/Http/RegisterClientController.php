<?php

namespace App\Domains\AiConnector\Http;

use App\Domains\AiConnector\ClientIds;
use App\Domains\AiConnector\RedirectUris;
use App\Domains\AiConnector\Scopes;
use Illuminate\Http\JsonResponse;

/**
 * Dynamic client registration (RFC 7591). Only Claude, ChatGPT or a program on the user's own computer (loopback)
 * can register. The answer is a signed client_id; nothing is stored.
 */
final class RegisterClientController
{
    private const array GRANT_TYPES = ['authorization_code', 'refresh_token'];

    public function __invoke(RegisterClientRequest $request): JsonResponse
    {
        $uris = $request->redirectUris();
        foreach ($uris as $uri) {
            if (! RedirectUris::allowed($uri)) {
                return OAuthError::json(400, 'invalid_redirect_uri', 'Alleen Claude, ChatGPT of een programma op de eigen computer (localhost) kunnen koppelen.');
            }
        }
        $types = $request->grantTypes();
        if (! in_array('authorization_code', $types, true) || array_diff($types, self::GRANT_TYPES) !== []) {
            return OAuthError::json(400, 'invalid_client_metadata', 'Alleen authorization_code en refresh_token worden ondersteund.');
        }
        $name = $request->clientName();

        return new JsonResponse([
            'client_id' => ClientIds::sign($name, $uris),
            'client_id_issued_at' => time(),
            'client_name' => $name,
            'redirect_uris' => $uris,
            'grant_types' => self::GRANT_TYPES,
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
            'scope' => implode(' ', Scopes::keys()),
        ], 201, OAuthError::NO_STORE);
    }
}
