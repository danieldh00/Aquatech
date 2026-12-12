<?php

namespace App\Domains\AiConnector\Http;

use App\Domains\AiConnector\ClientIds;
use App\Domains\AiConnector\Grants;
use Illuminate\Http\JsonResponse;

/**
 * Token revocation (RFC 7009): ends the consent of an access or refresh token of the calling app. An unknown token
 * also gets 200, so the answer reveals nothing.
 */
final class RevokeTokenController
{
    public function __invoke(RevokeTokenRequest $request, Grants $grants): JsonResponse
    {
        $client = ClientIds::verify($request->text('client_id'));
        $signed = $client !== null;
        // A consent taken over from the old application keeps the client_id the old application signed (ADR 0065).
        $client ??= ClientIds::unsigned($request->text('client_id'));
        if ($client === null) {
            return OAuthError::json(401, 'invalid_client', 'Onbekende app (client_id).');
        }
        $grants->revokeByToken($request->text('token'), $client, $signed);

        return new JsonResponse((object) [], 200, OAuthError::NO_STORE);
    }
}
