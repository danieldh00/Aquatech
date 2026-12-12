<?php

namespace App\Domains\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * A password hash of a random value, made once and cached. Checking against it costs the same as checking a real
 * hash, so a lookup for an unknown account takes as long as one for a known account (no account enumeration by time).
 */
final class DummyHash
{
    public static function value(): string
    {
        return Cache::rememberForever('auth:dummy-hash', static fn (): string => Hash::make(Str::random(40)));
    }
}
