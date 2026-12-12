<?php

namespace App\Domains\Mcp\Http;

use App\Domains\AiConnector\Endpoints;
use App\Domains\Mcp\McpServer;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks before the token: an Origin header (a browser) must be this server or a known AI app (against DNS rebinding),
 * and a given MCP protocol version must be one this server speaks.
 */
final class McpGuard
{
    private const string AI_APPS = '/^https:\/\/(claude\.ai|claude\.com|chatgpt\.com|chat\.openai\.com)$/';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $origin = $request->headers->get('Origin');
        if ($origin !== null && $origin !== Endpoints::origin() && preg_match(self::AI_APPS, $origin) !== 1) {
            return new JsonResponse(McpServer::failure(null, -32003, 'Verzoek van een andere site geweigerd.'), 403);
        }
        $version = $request->headers->get('Mcp-Protocol-Version');
        if ($version !== null && ! in_array($version, McpServer::PROTOCOL_VERSIONS, true)) {
            return new JsonResponse(McpServer::failure(null, -32600, 'Onbekende MCP-protocolversie '.mb_substr($version, 0, 20).'.'), 400);
        }

        return $next($request);
    }
}
