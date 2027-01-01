<?php

namespace App\Providers;

use App\Domains\Audit\AuditLog;
use App\Domains\Audit\FailedPasswordConfirmationResponse;
use App\Domains\Audit\RecordAuthEvents;
use App\Domains\Auth\DummyHash;
use App\Domains\Auth\EndPasswordOnlySignIns;
use App\Domains\Auth\LoginDelay;
use App\Domains\Auth\NotifyOwnerOfSecurityChanges;
use App\Domains\Auth\PasswordRehash;
use App\Domains\Auth\RecordLoginDelay;
use App\Domains\Auth\RequireConfirmedTwoFactor;
use App\Domains\Auth\UpdateUserPassword;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordConfirmationResponse as FailedPasswordConfirmationResponseContract;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Fortify;

/**
 * Headless Fortify for the SPA (ADR 0013): sign-in, TOTP 2FA with recovery codes, password change.
 */
final class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // In register(), so it is bound before any provider's boot() could resolve the contract.
        $this->app->singleton(FailedPasswordConfirmationResponseContract::class, FailedPasswordConfirmationResponse::class);
    }

    public function boot(): void
    {
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);

        // Fortify's own check, plus the rule for "Ingelogd blijven". Same answer for a wrong password and an unknown address.
        Fortify::authenticateUsing(static function (Request $request): ?User {
            $email = $request->input(Fortify::username());
            $password = $request->input('password');
            if (! is_string($email) || ! is_string($password)) {
                return null;
            }
            // Full row on purpose (exception to "no SELECT *"): this model becomes the signed-in user for the session,
            // the 2FA challenge and the login events, as in Fortify's own lookup.
            $user = User::query()->where('email', Str::lower($email))->first();
            // The old app signed in with a user name (ADR 0085): that still works for accounts taken over from it.
            if ($user === null && ! str_contains($email, '@') && $email !== '') {
                $user = User::query()->where('username', Str::lower($email))->first();
            }
            // Always one hash check, also for an unknown address, so the response time does not reveal which
            // addresses have an account (Fortify's own attempt() has a Timebox for this; this callback replaces it).
            $valid = Hash::check($password, $user === null ? DummyHash::value() : $user->password);
            // A disabled account (ADR 0020) gets the same answer as a wrong password, after the same hash check.
            if ($user === null || ! $valid || $user->isDisabled()) {
                return null;
            }
            // A webshop customer never signs in to the app (TAK-0170): a clear answer that points to the webshop, only after
            // the right password, so it reveals nothing to someone who guesses.
            if ($user->isCustomer()) {
                throw ValidationException::withMessages([Fortify::username() => [__('auth.customer_account')]]);
            }
            // A password taken over from the old app (ADR 0085) gets a hash of this app now.
            PasswordRehash::ifNeeded($user, $password);
            // "Ingelogd blijven" (ADR 0013) for a user with mandatory 2FA only once it is confirmed: the remember cookie
            // skips the 2FA step later, so without confirmed 2FA it would stand for a sign-in with the password alone.
            // Staff who do not need 2FA sign in with the password alone anyway, so they may use it (ADR 0198).
            if (RequireConfirmedTwoFactor::isMissingFor($user)) {
                $request->merge(['remember' => false]);
            }

            return $user;
        });

        // ASVS 2.2.1: slow down guessing. Per account+visitor, and per visitor over all accounts (an IPv6 visitor is its /64
        // network); the rising delay after repeated failures is in LoginDelay.
        RateLimiter::for('login', function (Request $request): array {
            $username = $request->input(Fortify::username());
            $email = Str::lower(is_string($username) ? $username : '');

            return [
                Limit::perMinute(5)->by($email.'|'.LoginDelay::visitor($request->ip()))->response(self::lockout('login')),
                Limit::perMinute(20)->by('ip:'.LoginDelay::visitor($request->ip()))->response(self::lockout('login')),
            ];
        });

        // All Fortify routes (confirm-password, password change, 2FA management, logout): per user, else per IP.
        RateLimiter::for('fortify', function (Request $request): Limit {
            // Sign-in and the 2FA challenge have their own limiters (login, two-factor).
            if ($request->routeIs('login.store', 'two-factor.login.store')) {
                return Limit::none();
            }

            $userId = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(10)
                ->by(is_string($userId) ? 'user:'.$userId : 'ip:'.LoginDelay::visitor($request->ip()))
                ->response(self::lockout('fortify'));
        });

        RateLimiter::for('two-factor', function (Request $request): Limit {
            $loginId = $request->session()->get('login.id');

            return Limit::perMinute(5)
                ->by(is_string($loginId) ? $loginId : 'ip:'.LoginDelay::visitor($request->ip()))
                ->response(self::lockout('two-factor'));
        });

        Event::subscribe(RecordAuthEvents::class);
        Event::subscribe(RecordLoginDelay::class);
        Event::subscribe(NotifyOwnerOfSecurityChanges::class);
        Event::listen(TwoFactorAuthenticationConfirmed::class, EndPasswordOnlySignIns::class);
    }

    /**
     * Throttle middleware does not dispatch Lockout, so the 429 response itself writes the audit entry.
     *
     * @return \Closure(Request, array<string, string>): JsonResponse
     */
    private static function lockout(string $scope): \Closure
    {
        return static function (Request $request, array $headers) use ($scope): JsonResponse {
            // One entry per scope+IP per minute, so a flood of blocked requests cannot flood the audit log.
            if (Cache::add('audit:lockout:'.$scope.':'.$request->ip(), true, 60)) {
                app(AuditLog::class)->record('auth.lockout', null, ['scope' => $scope]);
            }
            $retryAfter = $headers['Retry-After'] ?? null;

            return new JsonResponse(
                ['message' => __($scope === 'login' ? 'auth.throttle' : 'auth.too_many_attempts', ['seconds' => is_scalar($retryAfter) ? (string) $retryAfter : '60'])],
                429,
                $headers,
            );
        };
    }
}
