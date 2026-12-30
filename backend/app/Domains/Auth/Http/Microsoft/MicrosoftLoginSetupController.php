<?php

namespace App\Domains\Auth\Http\Microsoft;

use App\Domains\Audit\AuditLog;
use App\Domains\Auth\Microsoft\MicrosoftLogin;
use App\Domains\Mail\GraphSetup;
use App\Domains\Mail\GraphSetupError;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\LocalDay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Beheer > Koppelingen > Microsoft (inloggen): the state of the link, and the automatic setup. That is the setup of the
 * mail link (GraphSetup) with its own app registration, which may only sign people in. The secret goes straight into the
 * encrypted settings.
 */
final class MicrosoftLoginSetupController
{
    public function __construct(private readonly GraphSetup $setup) {}

    public function show(): JsonResponse
    {
        $login = new MicrosoftLogin;

        return new JsonResponse([
            'configured' => $login->configured(),
            'redirect_uri' => MicrosoftLogin::redirectUri(),
            'secret_until' => $login->secretUntil()?->toDateString(),
        ]);
    }

    public function start(Request $request): JsonResponse
    {
        $user = self::user($request);
        try {
            return new JsonResponse($this->setup->start($user->tenant_id, $user->id, purpose: GraphSetup::SIGN_IN));
        } catch (GraphSetupError $error) {
            return self::failed($error);
        }
    }

    public function poll(Request $request, string $id, AuditLog $audit): JsonResponse
    {
        $user = self::user($request);
        try {
            $outcome = $this->setup->poll($id, $user->tenant_id, $user->id, GraphSetup::SIGN_IN);
        } catch (GraphSetupError $error) {
            return self::failed($error);
        }
        $result = $outcome['result'] ?? null;
        if ($outcome['status'] !== 'done' || $result === null) {
            return new JsonResponse(['status' => $outcome['status'], 'message' => $outcome['message'] ?? null]);
        }

        $settings = new Settings;
        // Decided for one tenant, so another tenant starts without it (ADR 0183).
        if ((new MicrosoftLogin)->isOtherTenant($result['tenantId'])) {
            $settings->set('microsoftLoginTrustMfa', false);
        }
        $settings->set('microsoftLoginTenantId', $result['tenantId']);
        $settings->set('microsoftLoginClientId', $result['clientId']);
        $settings->set('microsoftLoginSecret', $result['secret']);
        $settings->set('microsoftLoginSecretUntil', LocalDay::of($result['expiresAt']));
        $this->setup->cancel($id, $user->tenant_id, $user->id);
        $audit->record('auth.microsoft_setup_done', $user->id, ['organization' => $result['organization'], 'client_id' => $result['clientId'], 'left_to_microsoft' => $settings->bool('microsoftLoginTrustMfa')]);

        return new JsonResponse(['status' => 'done', 'expiresAt' => $result['expiresAt'], 'organization' => $result['organization']]);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $user = self::user($request);
        $this->setup->cancel($id, $user->tenant_id, $user->id);

        return new JsonResponse(['ok' => true]);
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private static function failed(GraphSetupError $error): JsonResponse
    {
        return new JsonResponse(['code' => 'graph_setup_failed', 'message' => $error->getMessage()], $error->status);
    }
}
