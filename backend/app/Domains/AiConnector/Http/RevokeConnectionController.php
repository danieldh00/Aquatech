<?php

namespace App\Domains\AiConnector\Http;

use App\Domains\AiConnector\Grants;
use App\Domains\AiConnector\OAuthGrant;
use App\Domains\AiConnector\RedirectUris;
use App\Domains\Audit\AuditLog;
use App\Domains\Team\Rights;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Revokes a connection: one's own, or with the right beheer anyone's. Also works while the connection is switched
 * off, so access can always be taken away. Someone else's connection answers 404 as if it does not exist.
 */
final class RevokeConnectionController
{
    public function __invoke(Request $request, OAuthGrant $grant, Grants $grants, AuditLog $audit): Response
    {
        /** @var User $user */
        $user = $request->user();
        $own = $grant->user_id === $user->id;
        abort_if(! $own && ! $user->hasRight(Rights::MANAGE), 404);
        abort_if(! $grants->revoke($grant), 404);

        $audit->record('ai_connector.revoked', $user->id, [
            'connection' => $grant->id, 'app' => RedirectUris::host($grant->redirect_uri), 'owner' => $grant->user_id,
        ]);

        return new Response(status: 204);
    }
}
