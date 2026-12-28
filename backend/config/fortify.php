<?php

use App\Domains\Auth\DelayFailedLogins;
use App\Domains\Auth\GuardTwoFactorRoutes;
use Laravel\Fortify\Features;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

/*
 * Fortify runs headless (no views) behind the Vue SPA; see ADR 0013.
 * Routes live under /api/auth so the web container only has to proxy /api and /sanctum.
 */
return [
    'guard' => 'web',
    // Fortify only throttles login and the 2FA challenge itself; this covers every other auth route.
    // AuthenticateSession: a session whose password hash is stale (password changed elsewhere) is signed out here too.
    'middleware' => ['web', AuthenticateSession::class, DelayFailedLogins::class, GuardTwoFactorRoutes::class, 'throttle:fortify'],
    'auth_middleware' => 'auth',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'views' => false,
    'home' => '/',
    'prefix' => 'api/auth',
    'domain' => null,
    'lowercase_usernames' => true,
    'limiters' => [
        'login' => 'login',
        'two-factor' => 'two-factor',
        // Fortify 1.45 throttles confirm-password at 6 per minute by default; the 'fortify' limiter above (10 per minute per user,
        // with audit and lockout) already covers it, so this one only stays out of the way.
        'confirm-password' => '60,1',
    ],
    'redirects' => [
        'login' => null,
        'logout' => null,
        'password-confirmation' => null,
        'register' => null,
        'email-verification' => null,
        'password-reset' => null,
    ],
    'features' => [
        Features::updatePasswords(),
        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]),
    ],
];
