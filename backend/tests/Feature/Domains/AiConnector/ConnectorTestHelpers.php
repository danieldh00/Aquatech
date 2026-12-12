<?php

namespace Tests\Feature\Domains\AiConnector;

use App\Domains\AiConnector\Tokens;
use App\Domains\Settings\Modules;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Shared steps for the AI connection tests: switching the module, registering an app and running the consent flow
 * up to an authorization code, the way Claude does it.
 *
 * @phpstan-require-extends TestCase
 */
trait ConnectorTestHelpers
{
    protected const string REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    protected const string VERIFIER = 'een-geheime-verifier-van-minstens-drieenveertig-tekens-lang-0123';

    /** Switches the module `ai-koppeling` (Beheer > Modules) on or off. */
    protected function connectorOn(bool $on = true): void
    {
        $this->app->make(Modules::class)->update(['ai-koppeling' => $on]);
        // A fresh switch per request: the settings are read once per instance.
        $this->app->forgetInstance(Modules::class);
    }

    protected function registerClient(string $redirect = self::REDIRECT): string
    {
        $response = $this->postJson('/api/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [$redirect]])->assertCreated();
        $clientId = $response->json('client_id');
        $this->assertIsString($clientId);

        return $clientId;
    }

    protected static function challenge(string $verifier = self::VERIFIER): string
    {
        return Tokens::base64url(hash('sha256', $verifier, true));
    }

    /**
     * @param  array<string, string>  $overrides
     * @return TestResponse<Response>
     */
    protected function authorize(string $clientId, array $overrides = []): TestResponse
    {
        return $this->get('/api/oauth/authorize?'.http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT,
            'response_type' => 'code',
            'code_challenge' => self::challenge(),
            'code_challenge_method' => 'S256',
            'state' => 'staat-123',
            ...$overrides,
        ]));
    }

    /**
     * The id of the pending request from the redirect to the consent screen.
     *
     * @param  TestResponse<Response>  $response
     */
    protected function pendingId(TestResponse $response): string
    {
        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('http://localhost/app/koppelen?aanvraag=', $location);

        return $this->paramsOf($location)['aanvraag'];
    }

    /**
     * @return array<string, string>
     */
    protected function paramsOf(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);

        $strings = [];
        foreach ($params as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $strings[$key] = $value;
            }
        }

        return $strings;
    }

    /**
     * Runs register, authorize and allow; returns the client id and the code. Signs out afterwards, so later
     * requests do not carry the session of the user.
     *
     * @param  array<string, string>  $authorize
     * @return array{client: string, code: string}
     */
    protected function consent(User $user, array $authorize = []): array
    {
        $client = $this->registerClient();
        $id = $this->pendingId($this->authorize($client, $authorize));
        $redirect = $this->actingAs($user)->postJson("/api/ai-connector/requests/{$id}", ['decision' => 'allow'])->assertOk()->json('redirect');
        $this->assertIsString($redirect);
        $this->app['auth']->forgetGuards();

        return ['client' => $client, 'code' => $this->paramsOf($redirect)['code']];
    }

    /**
     * @param  array<string, string>  $overrides
     * @return TestResponse<Response>
     */
    protected function exchange(string $client, string $code, array $overrides = []): TestResponse
    {
        return $this->post('/api/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $client, 'code' => $code,
            'redirect_uri' => self::REDIRECT, 'code_verifier' => self::VERIFIER, ...$overrides,
        ]);
    }

    /**
     * Access and refresh token for this user (full flow).
     *
     * @return array{client: string, access: string, refresh: string}
     */
    protected function tokensFor(User $user): array
    {
        $consent = $this->consent($user);
        $response = $this->exchange($consent['client'], $consent['code'])->assertOk();

        return ['client' => $consent['client'], 'access' => $this->jsonString($response, 'access_token'), 'refresh' => $this->jsonString($response, 'refresh_token')];
    }

    /**
     * A string field of a JSON response; fails the test when it is missing or no string.
     *
     * @param  TestResponse<Response>  $response
     */
    protected function jsonString(TestResponse $response, string $key): string
    {
        $value = $response->json($key);
        $this->assertIsString($value, "JSON field {$key} is no string");

        return $value;
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    protected function assertOAuthError(TestResponse $response, string $error, int $status = Response::HTTP_BAD_REQUEST): void
    {
        $response->assertStatus($status)->assertJsonPath('error', $error);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }
}
