<?php

namespace App\Domains\AiConnector\Http;

use App\Domains\AiConnector\ConnectorGrant;
use App\Domains\AiConnector\Endpoints;
use App\Domains\AiConnector\GrantUser;
use App\Domains\AiConnector\Grants;
use App\Domains\AiConnector\Scopes;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware for the MCP endpoint: turns the Bearer access token into the user and checks that user again on
 * every request (GrantUser). With parameters (`AuthenticateConnectorToken::class.':offertes.concept'`) the consent
 * must hold each named scope and the user's role must still allow it. The consent is on the request as
 * `ConnectorGrant::ATTRIBUTE`.
 */
final class AuthenticateConnectorToken
{
    public function __construct(private readonly Grants $grants, private readonly GrantUser $grantUser) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $token = $request->bearerToken();
        $grant = $token === null ? null : $this->grants->findAccess($token);
        $user = $grant === null ? null : $this->grantUser->resolve($grant);
        if ($grant === null || $user === null) {
            return self::unauthorized();
        }
        foreach ($scopes as $scope) {
            if (! in_array($scope, $grant->scopes, true) || ! Scopes::allows($user, $scope)) {
                return new JsonResponse(['error' => 'insufficient_scope', 'error_description' => __('ai_connector.insufficient_scope')], 403, [
                    'WWW-Authenticate' => 'Bearer error="insufficient_scope", scope="'.implode(' ', $scopes).'"',
                ]);
            }
        }

        $this->grants->touch($grant);
        Auth::setUser($user);
        $request->setUserResolver(static fn () => $user);
        $request->attributes->set(ConnectorGrant::ATTRIBUTE, new ConnectorGrant($grant->id, $grant->scopes));

        return $next($request);
    }

    private static function unauthorized(): JsonResponse
    {
        $metadata = Endpoints::url('/.well-known/oauth-protected-resource'.Endpoints::MCP_PATH);

        return new JsonResponse(['error' => 'invalid_token', 'error_description' => __('ai_connector.invalid_token')], 401, [
            'WWW-Authenticate' => 'Bearer error="invalid_token", resource_metadata="'.$metadata.'"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
