<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Team\AppInviteMail;
use App\Domains\Team\TeamText;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/team/users/{user}/app-invite: mails a colleague the address of the mobile app with the steps to put it on
 * the home screen (Melding: TAK-0036). Only for an active account whose role has the right Mobiele app; the address
 * comes from the configured application URL, never from the Host header.
 */
final class InviteToAppController
{
    public function __invoke(Request $request, User $user, CompanyProfile $profile, AuditLog $audit): JsonResponse
    {
        StaffUser::orNotFound($user);
        /** @var User $actor */
        $actor = $request->user();

        if ($user->isDisabled()) {
            throw ValidationException::withMessages(['user' => [TeamText::get('invite_disabled')]]);
        }
        if (! $user->hasRight('mobiel.app')) {
            throw ValidationException::withMessages(['user' => [TeamText::get('app_invite_no_right')]]);
        }

        $url = rtrim(config()->string('app.url'), '/').'/pwa/';
        Mail::to($user->email)->queue(new AppInviteMail($user->name, $url, $profile->get()['name'], $actor->name));
        $audit->record('team.user_app_invited', $actor->id, ['target' => $user->id]);

        return new JsonResponse(['message' => TeamText::get('app_invite_sent')]);
    }
}
