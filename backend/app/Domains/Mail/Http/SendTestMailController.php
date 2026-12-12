<?php

namespace App\Domains\Mail\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Mail\MailAccount;
use App\Domains\Mail\TestMail;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/**
 * Queues a test mail to the signed-in administrator's own address, so it travels the real path (queue worker ->
 * Microsoft Graph). Only to the own address: this route can never send mail to someone else. 409 without settings.
 */
final class SendTestMailController
{
    public function __invoke(Request $request, MailAccount $account, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $source = $account->source();
        if ($source === 'none') {
            return new JsonResponse(['code' => 'mail_not_configured', 'message' => __('mail.not_configured')], 409);
        }

        Mail::to($user->email)->queue(new TestMail);
        $audit->record('mail.test_sent', $user->id, ['source' => $source]);

        return new JsonResponse(['message' => __('mail.test_queued', ['address' => $user->email]), 'source' => $source], 202);
    }
}
