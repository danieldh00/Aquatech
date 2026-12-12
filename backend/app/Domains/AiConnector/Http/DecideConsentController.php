<?php

namespace App\Domains\AiConnector\Http;

use App\Domains\AiConnector\GrantUser;
use App\Domains\AiConnector\Grants;
use App\Domains\AiConnector\PendingRequests;
use App\Domains\AiConnector\RedirectUris;
use App\Domains\AiConnector\Scopes;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Allow or deny on the consent screen. Allow records the consent with only the scopes the user may give and returns
 * the address back to the app with a one-time code; deny returns it with access_denied. The SPA then goes there.
 */
final class DecideConsentController
{
    public function __invoke(DecideConsentRequest $request, string $pendingId, PendingRequests $pending, ConsentGate $gate, Grants $grants, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $refused = $gate->refuse($user);
        if ($refused !== null) {
            return $refused;
        }
        $consent = $pending->take($pendingId, $user->id);
        if ($consent === null) {
            return new JsonResponse(['message' => __('ai_connector.request_gone'), 'code' => 'request_gone'], 404);
        }
        $host = RedirectUris::host($consent->redirectUri);

        if (! $request->allows()) {
            $audit->record('ai_connector.denied', $user->id, ['app' => $host]);

            return self::redirect(RedirectUris::withParams($consent->redirectUri, [
                'error' => 'access_denied', 'error_description' => 'De gebruiker heeft geweigerd.', 'state' => $consent->state,
            ]));
        }

        $scopes = Scopes::allowedFor($user, $consent->scopes);
        if ($scopes === []) {
            return new JsonResponse(['message' => __('ai_connector.no_scopes'), 'code' => 'no_scopes'], 403);
        }
        $code = $grants->createCode($consent, $user->id, GrantUser::fingerprint($user), $scopes);
        $audit->record('ai_connector.allowed', $user->id, ['app' => $host, 'scopes' => implode(' ', $scopes)]);

        return self::redirect(RedirectUris::withParams($consent->redirectUri, ['code' => $code, 'state' => $consent->state]));
    }

    private static function redirect(string $url): JsonResponse
    {
        return new JsonResponse(['redirect' => $url], headers: ['Cache-Control' => 'no-store']);
    }
}
