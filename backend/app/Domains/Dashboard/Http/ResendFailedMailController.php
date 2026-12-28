<?php

namespace App\Domains\Dashboard\Http;

use App\Domains\Dashboard\FailedMails;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Sends an undelivered mail again from the open tasks; the document kind decides which right is needed. */
final class ResendFailedMailController
{
    public function __invoke(Request $request, string $kind, string $id, FailedMails $mails): Response
    {
        /** @var User $user */
        $user = $request->user();
        $mails->resend($user, $kind, $id);

        return response()->noContent();
    }
}
