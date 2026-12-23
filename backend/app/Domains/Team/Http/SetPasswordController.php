<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Auth\PasswordTokens;
use App\Domains\Team\Invitation;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The set-password screen of the invitation (public: the one-time token from the mail is the proof).
 * Every failure gives the same answer, so the route does not reveal which addresses have an account.
 */
final class SetPasswordController
{
    public function __invoke(SetPasswordRequest $request, ShopSessions $shopSessions, AuditLog $audit): JsonResponse
    {
        $disabled = User::query()->where('email', $request->email())->whereNotNull('disabled_at')->exists();

        $status = $disabled ? Password::INVALID_TOKEN : Invitation::broker()->reset(
            ['email' => $request->email(), 'token' => $request->token(), 'password' => $request->password()],
            static function (User $user, string $password) use ($shopSessions, $audit): void {
                $user->forceFill([
                    'password' => $password,
                    'must_change_password' => false,
                    // The link went to this address, so it is verified. A new remember token ends "Ingelogd blijven".
                    'email_verified_at' => now(),
                    'remember_token' => Str::random(60),
                ])->save();
                // This link also serves for a lost password: the sessions in the shop end, and so does an open recovery link.
                $shopSessions->endAll($user->id);
                PasswordTokens::forget($user->email);
                $audit->record('auth.password_set', $user->id);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => [__('passwords.token')]]);
        }

        return new JsonResponse(['message' => __('passwords.reset')]);
    }
}
