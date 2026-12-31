<?php

namespace App\Domains\Mail;

use App\Domains\Auth\Microsoft\MicrosoftLogin;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Sets up mail via Microsoft Graph automatically (ADR 0047, port of hub/backend/src/platform/mail-graph-setup.js): the
 * administrator signs in at Microsoft with a code and a link (device code flow), after which this class creates in the
 * same Microsoft 365 tenant an app registration, a client secret and the application permission Mail.Send. The same
 * steps set up the app for signing in with Microsoft (purpose SIGN_IN, ADR 0186). The
 * administrator's sign-in is used only for this and never stored in the settings; only tenant ID, client ID and the
 * (encrypted) client secret of the new app are kept. Fixed Microsoft hosts only.
 *
 * A sign-in session lives in the cache (encrypted, at most 15 minutes) under a random id and belongs to one
 * organisation and user; another user or organisation never sees it.
 */
final class GraphSetup
{
    private const string LOGIN = 'https://login.microsoftonline.com/organizations/oauth2/v2.0';

    private const string GRAPH = 'https://graph.microsoft.com/v1.0';

    /**
     * The public Microsoft client the administrator signs in with: "Microsoft Graph Command Line Tools" (Graph
     * PowerShell), meant for signing in with Graph permissions such as Application.ReadWrite.All. The Azure CLI client
     * no longer works for this (AADSTS65002).
     */
    public const string CLIENT = '14d82eec-204b-4c2f-b7e8-296a70dab67e';

    /** What an administrator sets up: mail, or signing in with Microsoft (ADR 0186). Each has its own app registration. */
    public const string MAIL = 'mail';

    public const string SIGN_IN = 'sign-in';

    /** Reading and answering the aanvragen (ADR 0193). */
    public const string INQUIRIES = 'inquiries';

    /** The rights the administrator's own sign-in asks for, per purpose; the third one gives the consent, which INQUIRIES does not need. */
    private const array SCOPES = [
        self::MAIL => ['Application.ReadWrite.All', 'Organization.Read.All', 'AppRoleAssignment.ReadWrite.All'],
        self::SIGN_IN => ['Application.ReadWrite.All', 'Organization.Read.All', 'DelegatedPermissionGrant.ReadWrite.All'],
        self::INQUIRIES => ['Application.ReadWrite.All', 'Organization.Read.All'],
    ];

    private const string GRAPH_APP_ID = '00000003-0000-0000-c000-000000000000';

    public const string APP_NAME = 'AquaTech Hub mail';

    /** Tag by which an app created by AquaTech is recognised; an app with only the same name is never touched. */
    public const string APP_TAG = 'aquatech-hub-mail';

    public const string SIGN_IN_APP_NAME = 'AquaTech Hub inloggen';

    public const string SIGN_IN_APP_TAG = 'aquatech-hub-sign-in';

    public const string INQUIRIES_APP_NAME = 'AquaTech Hub Aanvragen';

    public const string INQUIRIES_APP_TAG = 'aquatech-hub-inquiries';

    /** The delegated permissions `openid` and `profile` of Microsoft Graph: fixed ids, the same in every tenant. */
    private const array SIGN_IN_PERMISSIONS = ['37f7f235-527c-4136-accd-4a02d197296e', '14dad69e-099b-42c9-810b-d002981feec1'];

    private const int SESSION_SECONDS = 900;

    private const int SECRET_MONTHS = 12;

    /**
     * Asks Microsoft for a sign-in code and link and opens a session for this organisation and user.
     *
     * @return array{id: string, userCode: string, verificationUri: string, expiresIn: int, interval: int}
     *
     * @throws GraphSetupError When Microsoft is unreachable or refuses.
     */
    public function start(string $tenantId, string $userId, string $sender = '', string $purpose = self::MAIL): array
    {
        $response = $this->send(fn () => Http::asForm()->timeout(20)->withoutRedirecting()->post(self::LOGIN.'/devicecode', [
            'client_id' => self::CLIENT,
            'scope' => implode(' ', array_map(fn (string $scope): string => 'https://graph.microsoft.com/'.$scope, self::SCOPES[$purpose])),
        ]));
        $deviceCode = $response->json('device_code');
        $userCode = $response->json('user_code');
        if ($response->status() !== 200) {
            throw new GraphSetupError(self::loginProblem((array) $response->json()));
        }
        $uri = self::text($response->json('verification_uri'));
        // The link the administrator opens in the own browser; only an https address of Microsoft is shown.
        if (! is_string($deviceCode) || $deviceCode === '' || ! is_string($userCode) || $userCode === '' || preg_match('#^https://([a-z0-9-]+\.)*microsoft(online)?\.com/#', $uri) !== 1) {
            throw new GraphSetupError(__('mail.graph_setup.no_code').' '.__('mail.graph_setup.manual_hint'));
        }

        $id = Str::lower(Str::random(32));
        $interval = max(5, self::int($response->json('interval'), 5));
        $expiresIn = min(self::SESSION_SECONDS, max(60, self::int($response->json('expires_in'), self::SESSION_SECONDS)));
        $this->save($id, [
            'tenant' => $tenantId,
            'user' => $userId,
            'sender' => $sender,
            'purpose' => $purpose,
            'device_code' => $deviceCode,
            'interval' => $interval,
            'next_poll' => 0,
            'expires_at' => time() + $expiresIn,
            'token' => null,
        ]);

        return [
            'id' => $id,
            'userCode' => $userCode,
            'verificationUri' => $uri,
            'expiresIn' => $expiresIn,
            'interval' => $interval,
        ];
    }

    /**
     * Asks once whether the administrator has signed in; if so, creates the app registration. A second poll while one
     * runs waits for the lock and never creates anything twice.
     *
     * @return array{status: 'pending'|'expired'|'denied'|'done', message?: string, result?: array{tenantId: string, clientId: string, secret: string, expiresAt: string, organization: string, sender: string}}
     *
     * @throws GraphSetupError When a Graph step fails; the session stays, so the same sign-in can try again.
     */
    public function poll(string $id, string $tenantId, string $userId, string $purpose = self::MAIL): array
    {
        $lock = Cache::lock('mail_graph_setup_lock:'.$id, 120);
        if (! $lock->get()) {
            return ['status' => 'pending'];
        }

        try {
            $session = $this->load($id);
            if ($session === null || $session['tenant'] !== $tenantId || $session['user'] !== $userId || $session['purpose'] !== $purpose) {
                return ['status' => 'expired', 'message' => __('mail.graph_setup.session_gone')];
            }
            if ($session['expires_at'] <= time()) {
                $this->forget($id);

                return ['status' => 'expired', 'message' => __('mail.graph_setup.code_expired')];
            }
            if (! is_string($session['token'])) {
                if ($session['next_poll'] > time()) {
                    return ['status' => 'pending'];
                }
                $session['next_poll'] = time() + $session['interval'];
                $this->save($id, $session);

                $response = $this->send(fn () => Http::asForm()->timeout(20)->withoutRedirecting()->post(self::LOGIN.'/token', [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:device_code',
                    'client_id' => self::CLIENT,
                    'device_code' => $session['device_code'],
                ]));
                if ($response->status() !== 200) {
                    return $this->notSignedIn($id, $session, (array) $response->json());
                }
                $token = $response->json('access_token');
                if (! is_string($token) || $token === '') {
                    $this->forget($id);

                    return ['status' => 'denied', 'message' => __('mail.graph_setup.refused').' '.__('mail.graph_setup.manual_hint')];
                }
                // The token stays briefly with the session until everything is set up: if a step fails, the same
                // session can try again without a new sign-in.
                $session['token'] = $token;
                $session['expires_at'] = time() + self::SESSION_SECONDS;
                $this->save($id, $session);
            }

            $result = match ($purpose) {
                self::SIGN_IN => $this->provisionSignIn($session['token']),
                self::INQUIRIES => $this->provisionInquiries($session['token']),
                default => $this->provision($session['token']),
            };

            return ['status' => 'done', 'result' => $result + ['sender' => $session['sender']]];
        } finally {
            $lock->release();
        }
    }

    /** Ends a session (cancelled, or finished after the result was saved): the sign-in token disappears from the cache. */
    public function cancel(string $id, string $tenantId, string $userId): void
    {
        $session = $this->load($id);
        if ($session !== null && $session['tenant'] === $tenantId && $session['user'] === $userId) {
            $this->forget($id);
        }
    }

    /**
     * Creates the app, its identity, the Mail.Send permission and a new client secret in the administrator's tenant
     * (an existing app created by AquaTech is reused and only gets a new secret).
     *
     * @return array{tenantId: string, clientId: string, secret: string, expiresAt: string, organization: string}
     *
     * @throws GraphSetupError When a step is refused.
     */
    public function provision(#[\SensitiveParameter] string $token): array
    {
        $organisation = $this->organisation($token);
        $graphPrincipal = $this->graphPrincipal($token);
        $role = null;
        foreach ((array) ($graphPrincipal['appRoles'] ?? []) as $appRole) {
            if (is_array($appRole) && ($appRole['value'] ?? null) === 'Mail.Send' && in_array('Application', (array) ($appRole['allowedMemberTypes'] ?? []), true)) {
                $role = $appRole;
                break;
            }
        }
        if ($role === null) {
            throw new GraphSetupError(__('mail.graph_setup.no_mail_send'));
        }

        $application = $this->existingApplication($token, self::APP_NAME, self::APP_TAG) ?? (array) $this->graph($token, 'POST', '/applications', [
            'displayName' => self::APP_NAME,
            'signInAudience' => 'AzureADMyOrg',
            'tags' => [self::APP_TAG],
            'requiredResourceAccess' => [['resourceAppId' => self::GRAPH_APP_ID, 'resourceAccess' => [['id' => $role['id'], 'type' => 'Role']]]],
        ], 'create_app')->json();
        [$applicationId, $appId] = self::applicationIds($application);

        $graphPrincipalId = self::text($graphPrincipal['id'] ?? null);
        $principalId = $this->principalId($token, $appId);
        $assignment = $this->send(fn () => $this->graphRequest($token)->post(self::GRAPH."/servicePrincipals/{$graphPrincipalId}/appRoleAssignedTo", [
            'principalId' => $principalId,
            'resourceId' => $graphPrincipalId,
            'appRoleId' => $role['id'],
        ]));
        $alreadyAssigned = $assignment->status() === 400 && preg_match('/already exists|MultipleObjects/i', $assignment->body()) === 1;
        if (! $alreadyAssigned) {
            $this->expectOk($assignment, 'mail_send');
        }

        return $this->newSecret($token, $applicationId) + ['tenantId' => $organisation['id'], 'clientId' => $appId, 'organization' => $organisation['name']];
    }

    /**
     * Creates the app for signing in with Microsoft (ADR 0186): only accounts of this tenant, only `openid` and `profile`,
     * with consent for everybody, so nobody gets a question at the first sign-in. The ID token tells whether a second
     * step was done (`amr`) and whether the account is a guest (`acct`). An existing app created by AquaTech is reused: it
     * keeps the addresses it has (another server of the same organisation) and gets this one and a new secret.
     *
     * @return array{tenantId: string, clientId: string, secret: string, expiresAt: string, organization: string}
     *
     * @throws GraphSetupError When a step is refused.
     */
    public function provisionSignIn(#[\SensitiveParameter] string $token): array
    {
        $organisation = $this->organisation($token);
        $graphPrincipalId = self::text($this->graphPrincipal($token)['id'] ?? null);
        $found = $this->existingApplication($token, self::SIGN_IN_APP_NAME, self::SIGN_IN_APP_TAG);
        $web = is_array($found['web'] ?? null) ? $found['web'] : [];
        $payload = [
            'web' => ['redirectUris' => array_values(array_unique([...array_filter((array) ($web['redirectUris'] ?? []), 'is_string'), MicrosoftLogin::redirectUri()]))],
            'optionalClaims' => ['idToken' => [['name' => 'amr', 'essential' => false], ['name' => 'acct', 'essential' => false]]],
        ];
        $application = $found ?? (array) $this->graph($token, 'POST', '/applications', $payload + [
            'displayName' => self::SIGN_IN_APP_NAME,
            'signInAudience' => 'AzureADMyOrg',
            'tags' => [self::SIGN_IN_APP_TAG],
            'requiredResourceAccess' => [['resourceAppId' => self::GRAPH_APP_ID, 'resourceAccess' => array_map(static fn (string $id): array => ['id' => $id, 'type' => 'Scope'], self::SIGN_IN_PERMISSIONS)]],
        ], 'create_app')->json();
        [$applicationId, $appId] = self::applicationIds($application);
        if ($found !== null) {
            $this->expectOk($this->send(fn () => $this->graphRequest($token)->patch(self::GRAPH."/applications/{$applicationId}", $payload)), 'update_app');
        }

        $principalId = $this->principalId($token, $appId);
        $grant = $this->send(fn () => $this->graphRequest($token)->post(self::GRAPH.'/oauth2PermissionGrants', [
            'clientId' => $principalId,
            'consentType' => 'AllPrincipals',
            'resourceId' => $graphPrincipalId,
            'scope' => 'openid profile',
        ]));
        $alreadyGranted = in_array($grant->status(), [400, 409], true) && preg_match('/already exists|MultipleObjects/i', $grant->body()) === 1;
        if (! $alreadyGranted) {
            $this->expectOk($grant, 'sign_in_consent');
        }

        return $this->newSecret($token, $applicationId) + ['tenantId' => $organisation['id'], 'clientId' => $appId, 'organization' => $organisation['name']];
    }

    /**
     * Only makes a client secret for the app that reads and answers the aanvragen (ADR 0193). The app itself comes from the
     * script that makes the mailboxes: Exchange limits it to those two, and a permission given here would open every mailbox.
     *
     * @return array{tenantId: string, clientId: string, secret: string, expiresAt: string, organization: string}
     *
     * @throws GraphSetupError When the app is not there or a step is refused.
     */
    public function provisionInquiries(#[\SensitiveParameter] string $token): array
    {
        $organisation = $this->organisation($token);
        $application = $this->existingApplication($token, self::INQUIRIES_APP_NAME, self::INQUIRIES_APP_TAG)
            ?? throw new GraphSetupError(__('mail.graph_setup.no_inquiries_app', ['name' => self::INQUIRIES_APP_NAME]), 409);
        [$applicationId, $appId] = self::applicationIds($application);

        return $this->newSecret($token, $applicationId) + ['tenantId' => $organisation['id'], 'clientId' => $appId, 'organization' => $organisation['name']];
    }

    /** @return array{id: string, name: string} */
    private function organisation(#[\SensitiveParameter] string $token): array
    {
        $row = $this->graph($token, 'GET', '/organization?$select=id,displayName', null, 'organization')->json('value.0');
        if (! is_array($row) || ! is_string($row['id'] ?? null) || preg_match(MailPatterns::GUID, $row['id']) !== 1) {
            throw new GraphSetupError(__('mail.graph_setup.no_organization'));
        }

        return ['id' => $row['id'], 'name' => mb_substr(self::text($row['displayName'] ?? null), 0, 100)];
    }

    /**
     * Microsoft Graph itself in this tenant: the owner of the permissions.
     *
     * @return array<array-key, mixed>
     */
    private function graphPrincipal(#[\SensitiveParameter] string $token): array
    {
        $principal = $this->graph($token, 'GET', "/servicePrincipals?\$filter=appId eq '".self::GRAPH_APP_ID."'&\$select=id,appRoles", null, 'graph')->json('value.0');

        return is_array($principal) ? $principal : [];
    }

    /**
     * The app an earlier setup made; null when there is none.
     *
     * @return array<array-key, mixed>|null
     *
     * @throws GraphSetupError When an app with this name is not (or not only) ours.
     */
    private function existingApplication(#[\SensitiveParameter] string $token, string $name, string $tag): ?array
    {
        $existing = $this->graph($token, 'GET', '/applications?$filter='.rawurlencode("displayName eq '".$name."'").'&$select=id,appId,tags,web', null, 'find_app');
        $found = array_values(array_filter((array) $existing->json('value', []), 'is_array'));
        if (count($found) > 1 || (count($found) === 1 && ! in_array($tag, (array) ($found[0]['tags'] ?? []), true))) {
            throw new GraphSetupError(__('mail.graph_setup.foreign_app', ['name' => $name]), 409);
        }

        return $found[0] ?? null;
    }

    /**
     * @param  array<array-key, mixed>  $application
     * @return array{0: string, 1: string} the object id and the client id
     */
    private static function applicationIds(array $application): array
    {
        $applicationId = self::text($application['id'] ?? null);
        $appId = self::text($application['appId'] ?? null);
        if (preg_match(MailPatterns::GUID, $appId) !== 1 || preg_match(MailPatterns::GUID, $applicationId) !== 1) {
            throw new GraphSetupError(__('mail.graph_setup.step_failed', ['step' => __('mail.graph_setup.steps.create_app'), 'status' => 200, 'code' => '']).' '.__('mail.graph_setup.manual_hint'));
        }

        return [$applicationId, $appId];
    }

    /** The identity of the app in this tenant, made when it is not there yet. */
    private function principalId(#[\SensitiveParameter] string $token, string $appId): string
    {
        $principal = $this->graph($token, 'GET', "/servicePrincipals?\$filter=appId eq '{$appId}'&\$select=id", null, 'principal')->json('value.0');
        if (! is_array($principal)) {
            $principal = (array) $this->graph($token, 'POST', '/servicePrincipals', ['appId' => $appId], 'create_principal')->json();
        }

        return self::text($principal['id'] ?? null);
    }

    /** @return array{secret: string, expiresAt: string} */
    private function newSecret(#[\SensitiveParameter] string $token, string $applicationId): array
    {
        $end = now()->addMonths(self::SECRET_MONTHS);
        $password = $this->graph($token, 'POST', "/applications/{$applicationId}/addPassword", [
            'passwordCredential' => ['displayName' => 'AquaTech Hub '.now()->toDateString(), 'endDateTime' => $end->toIso8601ZuluString()],
        ], 'secret');
        $secret = $password->json('secretText');
        if (! is_string($secret) || $secret === '') {
            throw new GraphSetupError(__('mail.graph_setup.no_secret'));
        }

        return ['secret' => $secret, 'expiresAt' => $end->toIso8601ZuluString()];
    }

    /**
     * Turns a Microsoft sign-in error into a Dutch message with a pointer to the manual steps.
     *
     * @param  array<array-key, mixed>  $body  The JSON answer of Microsoft (error, error_description).
     */
    public static function loginProblem(array $body): string
    {
        $description = is_string($body['error_description'] ?? null) ? $body['error_description'] : '';
        $code = preg_match('/AADSTS(\d{4,7})/', $description, $match) === 1 ? $match[1] : '';
        $key = 'mail.graph_setup.aadsts.'.$code;
        $text = $code !== '' && __($key) !== $key
            ? __($key)
            : ($code !== '' ? __('mail.graph_setup.refused_code', ['code' => $code]) : __('mail.graph_setup.refused'));

        return $text.' '.__('mail.graph_setup.manual_hint');
    }

    /**
     * The answer of the token endpoint while the administrator has not (yet) signed in.
     *
     * @param  array{tenant: string, user: string, sender: string, purpose: string, device_code: string, interval: int, next_poll: int, expires_at: int, token: string|null}  $session
     * @param  array<array-key, mixed>  $body
     * @return array{status: 'pending'|'expired'|'denied', message?: string}
     */
    private function notSignedIn(string $id, array $session, array $body): array
    {
        $code = is_string($body['error'] ?? null) ? $body['error'] : '';
        if ($code === 'authorization_pending') {
            return ['status' => 'pending'];
        }
        if ($code === 'slow_down') {
            $session['interval'] += 5;
            $session['next_poll'] = time() + $session['interval'];
            $this->save($id, $session);

            return ['status' => 'pending'];
        }
        $this->forget($id);
        if ($code === 'expired_token') {
            return ['status' => 'expired', 'message' => __('mail.graph_setup.code_expired')];
        }
        if ($code === 'authorization_declined' && ! str_contains(self::text($body['error_description'] ?? null), 'AADSTS')) {
            return ['status' => 'denied', 'message' => __('mail.graph_setup.declined').' '.__('mail.graph_setup.manual_hint')];
        }

        return ['status' => 'denied', 'message' => self::loginProblem($body)];
    }

    private function graphRequest(#[\SensitiveParameter] string $token): PendingRequest
    {
        return Http::withToken($token)->acceptJson()->asJson()->timeout(20)->withoutRedirecting();
    }

    /**
     * One Graph call with the administrator's token; a refusal becomes a readable error.
     *
     * @param  array<string, mixed>|null  $payload
     */
    private function graph(#[\SensitiveParameter] string $token, string $method, string $path, ?array $payload, string $step): Response
    {
        $response = $this->send(fn () => $method === 'GET'
            ? $this->graphRequest($token)->get(self::GRAPH.$path)
            : $this->graphRequest($token)->post(self::GRAPH.$path, $payload ?? []));
        $this->expectOk($response, $step);

        return $response;
    }

    /** @throws GraphSetupError When the status is not a success; a 401/403 points at the needed admin role. */
    private function expectOk(Response $response, string $step): void
    {
        if ($response->successful()) {
            return;
        }
        $errorCode = $response->json('error.code');
        $code = is_string($errorCode) ? ' ('.mb_substr($errorCode, 0, 60).')' : '';
        $doing = __('mail.graph_setup.steps.'.$step);
        if (in_array($response->status(), [401, 403], true)) {
            throw new GraphSetupError(__('mail.graph_setup.forbidden', ['step' => $doing, 'code' => $code]));
        }
        throw new GraphSetupError(__('mail.graph_setup.step_failed', ['step' => $doing, 'status' => $response->status(), 'code' => $code]).' '.__('mail.graph_setup.manual_hint'));
    }

    /**
     * Runs one request; a network failure becomes a readable error (never the request details).
     *
     * @param  callable(): Response  $request
     */
    private function send(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException) {
            throw new GraphSetupError(__('mail.graph_setup.unreachable'));
        }
    }

    /** @return array{tenant: string, user: string, sender: string, purpose: string, device_code: string, interval: int, next_poll: int, expires_at: int, token: string|null}|null */
    private function load(string $id): ?array
    {
        $stored = Cache::get(self::key($id));
        if (! is_string($stored)) {
            return null;
        }
        try {
            $session = json_decode(Crypt::decryptString($stored), true, 4, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }
        if (! is_array($session)) {
            return null;
        }
        foreach (['tenant', 'user', 'sender', 'purpose', 'device_code'] as $field) {
            if (! is_string($session[$field] ?? null)) {
                return null;
            }
        }
        $token = $session['token'] ?? null;

        return [
            'tenant' => $session['tenant'],
            'user' => $session['user'],
            'sender' => $session['sender'],
            'purpose' => $session['purpose'],
            'device_code' => $session['device_code'],
            'interval' => self::int($session['interval'] ?? null, 5),
            'next_poll' => self::int($session['next_poll'] ?? null, 0),
            'expires_at' => self::int($session['expires_at'] ?? null, 0),
            'token' => is_string($token) ? $token : null,
        ];
    }

    /** A string from a JSON answer, or '' when it is something else. */
    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /** A whole number from a JSON answer, or the default when it is something else. */
    private static function int(mixed $value, int $default): int
    {
        return is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : $default;
    }

    /** @param  array{tenant: string, user: string, sender: string, purpose: string, device_code: string, interval: int, next_poll: int, expires_at: int, token: string|null}  $session */
    private function save(string $id, array $session): void
    {
        Cache::put(self::key($id), Crypt::encryptString((string) json_encode($session)), max(1, $session['expires_at'] - time()));
    }

    private function forget(string $id): void
    {
        Cache::forget(self::key($id));
    }

    private static function key(string $id): string
    {
        return 'mail_graph_setup:'.$id;
    }
}
