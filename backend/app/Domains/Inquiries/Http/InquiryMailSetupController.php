<?php

namespace App\Domains\Inquiries\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\Mail\InquiryConversation;
use App\Domains\Inquiries\Mail\InquiryMailbox;
use App\Domains\Mail\GraphSetup;
use App\Domains\Mail\GraphSetupError;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\LocalDay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Beheer > Koppelingen > Websites: the mailboxes of the aanvragen (ADR 0193). The setup of the mail link (GraphSetup) for
 * the app that Exchange limits to those two mailboxes. The secret goes straight into the encrypted settings.
 */
final class InquiryMailSetupController
{
    public function __construct(private readonly GraphSetup $setup) {}

    public function show(): JsonResponse
    {
        $boxes = [];
        foreach (InquiryConversation::state() as $site => $box) {
            $boxes[] = ['site' => $site, 'label' => Inquiry::SITES[$site]['label'], 'mailbox' => $box['mailbox'], 'read_at' => $box['read_at'], 'error' => $box['error']];
        }

        return new JsonResponse(['allowed' => InquiryMailbox::allowed(), 'configured' => InquiryMailbox::configured(), 'secret_until' => InquiryMailbox::secretUntil()?->toDateString(), 'boxes' => $boxes], 200, ['Cache-Control' => 'no-store']);
    }

    public function start(Request $request): JsonResponse
    {
        if (! InquiryMailbox::allowed()) {
            return new JsonResponse(['code' => 'test_stand', 'message' => 'Dit is een testomgeving. Alleen de echte Hub mag de postvakken lezen, anders raakt mail verdeeld over twee systemen.'], 409);
        }
        $user = self::user($request);
        try {
            return new JsonResponse($this->setup->start($user->tenant_id, $user->id, purpose: GraphSetup::INQUIRIES));
        } catch (GraphSetupError $error) {
            return self::failed($error);
        }
    }

    public function poll(Request $request, string $id, AuditLog $audit): JsonResponse
    {
        $user = self::user($request);
        try {
            $outcome = $this->setup->poll($id, $user->tenant_id, $user->id, GraphSetup::INQUIRIES);
        } catch (GraphSetupError $error) {
            return self::failed($error);
        }
        $result = $outcome['result'] ?? null;
        if ($outcome['status'] !== 'done' || $result === null) {
            return new JsonResponse(['status' => $outcome['status'], 'message' => $outcome['message'] ?? null]);
        }

        $settings = new Settings;
        $settings->set('inquiryMailTenantId', $result['tenantId']);
        $settings->set('inquiryMailClientId', $result['clientId']);
        $settings->set('inquiryMailSecret', $result['secret']);
        $settings->set('inquiryMailSecretUntil', LocalDay::of($result['expiresAt']));
        $settings->set('inquiryMailState', []);
        $this->setup->cancel($id, $user->tenant_id, $user->id);
        $audit->record('inquiries.mail_setup_done', $user->id, ['organization' => $result['organization'], 'client_id' => $result['clientId']]);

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
