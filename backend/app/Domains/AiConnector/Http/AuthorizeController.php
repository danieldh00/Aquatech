<?php

namespace App\Domains\AiConnector\Http;

use App\Domains\AiConnector\ClientIds;
use App\Domains\AiConnector\Endpoints;
use App\Domains\AiConnector\PendingRequest;
use App\Domains\AiConnector\PendingRequests;
use App\Domains\AiConnector\RedirectUris;
use App\Domains\AiConnector\Scopes;
use Illuminate\Http\RedirectResponse;

/**
 * The start of a connection: checks the authorization request (client, return address, PKCE with S256, resource,
 * scopes) and sends the browser to the consent screen of the SPA, which sits behind the normal sign-in (with 2FA).
 * Errors go back to the app once its return address is trusted; before that they go to the consent screen.
 */
final class AuthorizeController
{
    public function __invoke(AuthorizeRequest $request, PendingRequests $pending): RedirectResponse
    {
        $client = ClientIds::verify($request->text('client_id'));
        if ($client === null) {
            return AuthorizeRequest::toConsentError('onbekende_app');
        }
        $redirectUri = $client->redirectUri($request->text('redirect_uri'));
        if ($redirectUri === null) {
            return AuthorizeRequest::toConsentError('terugkeeradres');
        }

        $state = mb_substr($request->text('state'), 0, 500);
        $fail = static fn (string $error, string $description): RedirectResponse => self::back($redirectUri, ['error' => $error, 'error_description' => $description, 'state' => $state]);

        if ($request->text('response_type') !== 'code') {
            return $fail('unsupported_response_type', 'Alleen response_type=code.');
        }
        $challenge = $request->text('code_challenge');
        if ($request->text('code_challenge_method') !== 'S256' || preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge) !== 1) {
            return $fail('invalid_request', 'PKCE met S256 is verplicht.');
        }
        $resource = $request->text('resource');
        if ($resource !== '' && rtrim($resource, '/') !== Endpoints::resource()) {
            return $fail('invalid_target', 'Onbekende server (resource).');
        }
        $scopes = Scopes::parse($request->text('scope'));
        if ($scopes === null) {
            return $fail('invalid_scope', 'Onbekend recht gevraagd.');
        }

        $id = $pending->put(new PendingRequest($client->hash, $client->name, $redirectUri, $state, $challenge, $scopes, Endpoints::resource()));

        return new RedirectResponse(Endpoints::url(Endpoints::CONSENT_PATH).'?'.http_build_query(['aanvraag' => $id]), 302, ['Cache-Control' => 'no-store']);
    }

    /**
     * @param  array<string, string>  $params
     */
    public static function back(string $redirectUri, array $params): RedirectResponse
    {
        return new RedirectResponse(RedirectUris::withParams($redirectUri, $params), 302, ['Cache-Control' => 'no-store']);
    }
}
