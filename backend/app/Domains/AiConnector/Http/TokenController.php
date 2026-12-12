<?php

namespace App\Domains\AiConnector\Http;

use App\Domains\AiConnector\ClientIds;
use App\Domains\AiConnector\ConnectorSwitch;
use App\Domains\AiConnector\Grants;
use App\Domains\AiConnector\GrantUser;
use Illuminate\Http\JsonResponse;

/**
 * Token endpoint: exchanges an authorization code (with PKCE) or a refresh token (rotation) for new tokens. When the
 * account may no longer connect (disabled, new password, customer role), the consent ends.
 */
final class TokenController
{
    public function __invoke(TokenRequest $request, Grants $grants, GrantUser $grantUser, ConnectorSwitch $switch): JsonResponse
    {
        $client = ClientIds::verify($request->text('client_id'));
        // A consent taken over from the old application keeps its client_id, signed with the old secret (ADR 0065).
        $signed = $client !== null;
        if ($client === null && $request->text('grant_type') === 'refresh_token') {
            $client = ClientIds::unsigned($request->text('client_id'));
        }
        if ($client === null) {
            return OAuthError::json(401, 'invalid_client', 'Onbekende app (client_id).');
        }
        // Checked before the exchange, so switching the connection off for a while does not use up the app's tokens.
        if (! $switch->isOn()) {
            return OAuthError::json(400, 'invalid_grant', 'De AI-koppeling staat uit. Vraag een beheerder om hem aan te zetten.');
        }
        $resource = rtrim($request->text('resource'), '/');

        $result = match ($request->text('grant_type')) {
            'authorization_code' => $grants->exchangeCode($request->text('code'), $client, $request->text('redirect_uri'), $request->text('code_verifier'), $resource),
            'refresh_token' => $grants->refresh($request->text('refresh_token'), $client, $resource, $signed),
            default => null,
        };
        if ($result === null) {
            return OAuthError::json(400, 'unsupported_grant_type', 'Alleen authorization_code en refresh_token.');
        }
        if ($result->failed() || $result->grant === null) {
            return OAuthError::json(400, $result->error, $result->description);
        }
        if ($grantUser->resolve($result->grant) === null) {
            $grants->revoke($result->grant);

            return OAuthError::json(400, 'invalid_grant', 'Deze koppeling geldt niet meer. Koppel de app opnieuw.');
        }

        return new JsonResponse([
            'access_token' => $result->accessToken,
            'token_type' => 'Bearer',
            'expires_in' => $result->expiresIn,
            'refresh_token' => $result->refreshToken,
            'scope' => implode(' ', $result->grant->scopes),
        ], 200, OAuthError::NO_STORE);
    }
}
