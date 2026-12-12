<?php

namespace App\Domains\AiConnector\Http;

use App\Domains\AiConnector\Endpoints;
use App\Domains\AiConnector\Scopes;
use Illuminate\Http\JsonResponse;

/**
 * Metadata of the MCP server as protected resource (RFC 9728); public at /.well-known/oauth-protected-resource.
 */
final class ProtectedResourceMetadataController
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse([
            'resource' => Endpoints::resource(),
            'authorization_servers' => [Endpoints::origin()],
            'scopes_supported' => Scopes::keys(),
            'bearer_methods_supported' => ['header'],
            'resource_name' => 'AquaTech',
        ], headers: ['Cache-Control' => 'no-store']);
    }
}
