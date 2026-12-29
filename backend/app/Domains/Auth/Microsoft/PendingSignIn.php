<?php

namespace App\Domains\Auth\Microsoft;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;

/**
 * A sign-in that is under way at Microsoft, kept in the session of the browser that started it. It works once and for ten
 * minutes: `take()` removes it before anything is checked.
 */
final readonly class PendingSignIn
{
    private const string KEY = 'microsoft_sign_in';

    private const int SECONDS = 600;

    private function __construct(
        public string $state,
        public string $nonce,
        public string $verifier,
        /** The user who links an account in Mijn profiel; null = signing in. */
        public ?string $linkFor,
        public bool $remember,
        /** The page of the app to open after signing in; the app checks it (`safeRedirect`). */
        public string $back,
    ) {}

    public static function start(Session $session, ?string $linkFor = null, bool $remember = false, string $back = ''): self
    {
        $pending = new self(Str::random(40), Str::random(40), Str::random(64), $linkFor, $remember, $back);
        $session->put(self::KEY, get_object_vars($pending) + ['until' => now()->getTimestamp() + self::SECONDS]);

        return $pending;
    }

    /** @throws MicrosoftSignInError When this browser started no sign-in with this state, or too long ago. */
    public static function take(Session $session, string $state): self
    {
        $stored = $session->pull(self::KEY);
        if (! is_array($stored) || ! is_string($stored['state'] ?? null) || ! hash_equals($stored['state'], $state) || ! is_int($stored['until'] ?? null) || $stored['until'] < now()->getTimestamp()) {
            throw new MicrosoftSignInError('expired');
        }
        $text = static fn (string $key): string => is_string($stored[$key] ?? null) ? $stored[$key] : '';

        return new self($state, $text('nonce'), $text('verifier'), $text('linkFor') === '' ? null : $text('linkFor'), ($stored['remember'] ?? false) === true, $text('back'));
    }
}
