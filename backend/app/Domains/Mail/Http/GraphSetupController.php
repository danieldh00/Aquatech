<?php

namespace App\Domains\Mail\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Mail\GraphSetup;
use App\Domains\Mail\GraphSetupError;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\LocalDay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Beheer > Koppelingen > Microsoft 365 (mail): the automatic setup (port of the old app's /api/admin/mail/graph-setup).
 * The session belongs to the signed-in user and organisation, never to an id from the input alone. The secret of the
 * new app goes straight into the encrypted settings; the browser only gets tenant ID, client ID and expiry date.
 */
final class GraphSetupController
{
    public function __construct(private readonly GraphSetup $setup) {}

    /** POST /api/admin/mail/graph-setup: asks Microsoft for a code and a link. */
    public function start(StartGraphSetupRequest $request): JsonResponse
    {
        $user = self::user($request);
        $sender = $request->validated('from');
        try {
            return new JsonResponse($this->setup->start($user->tenant_id, $user->id, is_string($sender) ? trim($sender) : ''));
        } catch (GraphSetupError $error) {
            return self::failed($error);
        }
    }

    /** POST /api/admin/mail/graph-setup/{id}/poll: pending, expired, denied, or done (then everything is stored). */
    public function poll(Request $request, string $id, AuditLog $audit): JsonResponse
    {
        $user = self::user($request);
        try {
            $outcome = $this->setup->poll($id, $user->tenant_id, $user->id);
        } catch (GraphSetupError $error) {
            return self::failed($error);
        }
        $result = $outcome['result'] ?? null;
        if ($outcome['status'] !== 'done' || $result === null) {
            return new JsonResponse(['status' => $outcome['status'], 'message' => $outcome['message'] ?? null]);
        }

        $settings = new Settings;
        $settings->set('mailGraphTenantId', $result['tenantId']);
        $settings->set('mailGraphClientId', $result['clientId']);
        $settings->set('mailGraphSecret', $result['secret']);
        $settings->set('mailGraphSecretUntil', LocalDay::of($result['expiresAt']));
        if ($result['sender'] !== '') {
            $settings->set('mailSender', $result['sender']);
        }
        $this->setup->cancel($id, $user->tenant_id, $user->id);
        $audit->record('mail.graph_setup_done', $user->id, ['organization' => $result['organization'], 'client_id' => $result['clientId']]);

        return new JsonResponse([
            'status' => 'done',
            'tenantId' => $result['tenantId'],
            'clientId' => $result['clientId'],
            'expiresAt' => $result['expiresAt'],
            'organization' => $result['organization'],
        ]);
    }

    /** DELETE /api/admin/mail/graph-setup/{id}: breaks off a sign-in. */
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
