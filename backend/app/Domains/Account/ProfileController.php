<?php

namespace App\Domains\Account;

use App\Domains\Audit\AuditLog;
use App\Domains\Auth\SecurityChangeMail;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/**
 * "Mijn profiel": reads and changes the own name, e-mail address, phone and personal preferences. Only the own account,
 * never an id from the request. A different e-mail address is not verified any more (like the old app).
 */
final class ProfileController
{
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return new JsonResponse(ProfileData::of($user));
    }

    public function update(UpdateProfileRequest $request, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $emailChanged = $request->emailChanged($user);

        // The news markers in the same column stay as they are; only the two keys of the form change.
        $preferences = $user->preferences ?? [];
        unset($preferences['startPage']);
        if ($request->startPage() !== '') {
            $preferences['startPage'] = $request->startPage();
        }
        $preferences['mailCopy'] = $request->mailCopy();

        $before = ProfileData::of($user);
        $oldEmail = $user->email;
        $user->forceFill([
            'name' => $request->name(),
            'email' => $request->email(),
            'phone' => $request->phone(),
            'preferences' => $preferences,
        ]);
        if ($emailChanged) {
            $user->forceFill(['email_verified_at' => null]);
        }
        $user->save();

        if ($emailChanged) {
            // The old address is the owner's: an attacker who knows the password cannot move the sign-in name unnoticed.
            Mail::to($oldEmail)->queue(new SecurityChangeMail('e-mailadres gewijzigd naar '.$user->email));
        }

        $changed = array_keys(array_diff_assoc(ProfileData::of($user), $before));
        if ($changed !== []) {
            $audit->record('account.profile_updated', $user->id, ['fields' => implode(',', $changed)]);
        }

        return new JsonResponse(ProfileData::of($user));
    }
}
