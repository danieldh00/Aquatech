<?php

namespace App\Domains\AiConnector\Http;

use App\Domains\AiConnector\Endpoints;
use App\Domains\AiConnector\Scopes;
use Illuminate\Http\JsonResponse;

/**
 * Metadata of the authorization server (RFC 8414); public at /.well-known/oauth-authorization-server.
 */
final class AuthorizationServerMetadataController
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse([
            'issuer' => Endpoints::origin(),
            'authorization_endpoint' => Endpoints::url(Endpoints::AUTHORIZE_PATH),
            'token_endpoint' => Endpoints::url(Endpoints::TOKEN_PATH),
            'registration_endpoint' => Endpoints::url(Endpoints::REGISTER_PATH),
            'revocation_endpoint' => Endpoints::url(Endpoints::REVOKE_PATH),
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'revocation_endpoint_auth_methods_supported' => ['none'],
            'scopes_supported' => Scopes::keys(),
            'authorization_response_iss_parameter_supported' => true,
        ], headers: ['Cache-Control' => 'no-store']);
    }
}
