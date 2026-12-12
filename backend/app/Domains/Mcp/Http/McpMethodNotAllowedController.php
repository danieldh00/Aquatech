<?php

namespace App\Domains\Mcp\Http;

use App\Domains\Mcp\McpServer;
use Illuminate\Http\JsonResponse;

/** The MCP endpoint only takes POST: there is no own stream (Server-Sent Events) and there are no sessions. */
final class McpMethodNotAllowedController
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(McpServer::failure(null, -32000, 'Gebruik POST.'), 405, ['Allow' => 'POST']);
    }
}
