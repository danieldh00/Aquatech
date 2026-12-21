<?php

namespace App\Support\ApiToken;

use App\Domains\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * A bearer token for a machine caller (the health API of TAK-0314, the backup pull API of ADR 0165). Only its SHA-256
 * hash is stored (one setting per token), so the app never keeps the token itself; it is shown once when it is made.
 * A new token replaces the old one at once. Without a stored hash every call is refused.
 *
 * The setting is the source of truth. A copy of the hash in the storage volume lets the caller still be recognised
 * while the database is unreachable; it is rewritten whenever it differs from the setting, for example after a
 * restore.
 *
 * The stored hash is kept for a few seconds in the file cache, so a flood of calls (wrong tokens included) costs at
 * most one settings read per interval, also while the database is down.
 */
abstract class HashedApiToken
{
    /** The setting that holds `hash` and `set_at`. */
    protected const string SETTING = '';

    /** File-cache key of the stored hash (empty string: no token set). */
    public const string CACHE_KEY = '';

    /** File name of the copy of the hash in storage/app/private. */
    protected const string COPY_FILE = '';

    /** 32 random bytes as hex: 64 characters, made for this purpose only. */
    private const int BYTES = 32;

    private const int CACHE_SECONDS = 10;

    public function __construct(private readonly Settings $settings) {}

    /** Makes a new token, stores only its hash and returns the token itself (to show once). */
    public function generate(): string
    {
        $token = bin2hex(random_bytes(self::BYTES));
        $hash = hash('sha256', $token);
        $this->settings->set(static::SETTING, ['hash' => $hash, 'set_at' => CarbonImmutable::now()->utc()->toIso8601String()]);
        $this->writeCopy($hash);
        Cache::store('file')->put(static::CACHE_KEY, $hash, self::CACHE_SECONDS);

        return $token;
    }

    /**
     * Whether a token is set and since when; never the hash.
     *
     * @return array{set: bool, set_at: string|null}
     */
    public function status(): array
    {
        $setAt = $this->settings->array(static::SETTING)['set_at'] ?? null;

        return ['set' => self::validHash($this->settings->array(static::SETTING)['hash'] ?? null) !== null, 'set_at' => is_string($setAt) ? $setAt : null];
    }

    /**
     * Compares the given token with the stored hash in constant time. Both sides are SHA-256 hex digests of equal
     * length, so the length of a wrong token tells nothing either.
     */
    public function matches(?string $token): bool
    {
        if ($token === null || $token === '') {
            return false;
        }
        $hash = $this->storedHash();

        return $hash !== null && hash_equals($hash, hash('sha256', $token));
    }

    /** The cached hash, else the hash from the setting or its copy, which is then cached for a few seconds. */
    private function storedHash(): ?string
    {
        $cached = Cache::store('file')->get(static::CACHE_KEY);
        if (is_string($cached)) {
            return self::validHash($cached);
        }
        $hash = $this->readHash();
        Cache::store('file')->put(static::CACHE_KEY, $hash ?? '', self::CACHE_SECONDS);

        return $hash;
    }

    /** The hash from the setting (keeping the copy in step), or the copy when the database cannot be read. */
    private function readHash(): ?string
    {
        try {
            $hash = self::validHash($this->settings->array(static::SETTING)['hash'] ?? null);
        } catch (Throwable) {
            return self::validHash(@file_get_contents($this->copyPath()));
        }
        if (self::validHash(@file_get_contents($this->copyPath())) !== $hash) {
            $this->writeCopy($hash);
        }

        return $hash;
    }

    private static function validHash(mixed $hash): ?string
    {
        return is_string($hash) && preg_match('/^[0-9a-f]{64}$/', $hash) === 1 ? $hash : null;
    }

    private function copyPath(): string
    {
        return storage_path('app/private/'.static::COPY_FILE);
    }

    /** Writes the copy (empty without a hash, which matches nothing); owner-only. A failure only costs the fallback. */
    private function writeCopy(?string $hash): void
    {
        $path = $this->copyPath();
        if (! is_dir(dirname($path))) {
            @mkdir(dirname($path), 0700, true);
        }
        if (@file_put_contents($path, $hash ?? '', LOCK_EX) !== false) {
            @chmod($path, 0600);
        }
    }
}
