<?php

namespace App\Domains\Mcp\Http;

use App\Domains\AiConnector\ConnectorGrant;
use App\Domains\Mcp\McpCall;
use App\Domains\Mcp\McpServer;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * POST /app/mcp: one JSON-RPC message, or a list of at most five (older apps). The answer is plain JSON; a request
 * with only notifications gets 202 without a body. Every message works as the user of the token, with the rights of
 * the role at this moment and at most the scopes of the consent.
 */
final class McpController
{
    private const int MAX_BATCH = 5;

    public function __invoke(Request $request, McpServer $server): JsonResponse|Response
    {
        $user = $request->user();
        $grant = $request->attributes->get(ConnectorGrant::ATTRIBUTE);
        if (! $user instanceof User || ! $grant instanceof ConnectorGrant) {
            return new JsonResponse(McpServer::failure(null, -32001, 'Inloggen is nodig.'), 401);
        }
        $body = json_decode($request->getContent(), true);
        $batch = is_array($body) && array_is_list($body);
        $messages = $batch ? $body : [$body];
        if ($messages === [] || count($messages) > self::MAX_BATCH) {
            return self::json(McpServer::failure(null, -32600, 'Ongeldig verzoek.'), 400);
        }

        $call = new McpCall($user, $grant);
        $answers = [];
        foreach ($messages as $message) {
            $answer = $server->handle($message, $call);
            if ($answer !== null) {
                $answers[] = $answer;
            }
        }
        if ($answers === []) {
            return new Response('', 202, ['Cache-Control' => 'no-store']);
        }

        return self::json($batch ? $answers : $answers[0], 200);
    }

    /**
     * @param  array<mixed>  $data
     */
    private static function json(array $data, int $status): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
