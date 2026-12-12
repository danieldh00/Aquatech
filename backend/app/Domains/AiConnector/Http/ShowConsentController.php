<?php

namespace App\Domains\AiConnector\Http;

use App\Domains\AiConnector\PendingRequests;
use App\Domains\AiConnector\RedirectUris;
use App\Domains\AiConnector\Scopes;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The consent screen: which app asks, where it returns to, and the scopes this user may give it.
 */
final class ShowConsentController
{
    public function __invoke(Request $request, string $pendingId, PendingRequests $pending, ConsentGate $gate): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $refused = $gate->refuse($user);
        if ($refused !== null) {
            return $refused;
        }
        $consent = $pending->claim($pendingId, $user->id);
        if ($consent === null) {
            return new JsonResponse(['message' => __('ai_connector.request_gone'), 'code' => 'request_gone'], 404);
        }
        $scopes = Scopes::allowedFor($user, $consent->scopes);
        if ($scopes === []) {
            return new JsonResponse(['message' => __('ai_connector.no_scopes'), 'code' => 'no_scopes'], 403);
        }

        return new JsonResponse(['data' => [
            'app' => $consent->appLabel(),
            'host' => RedirectUris::host($consent->redirectUri),
            'account' => $user->name,
            'scopes' => ConnectionData::scopes($scopes),
        ]], headers: ['Cache-Control' => 'no-store']);
    }
}
