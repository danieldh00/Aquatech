<?php

namespace App\Domains\Backups;

use Carbon\CarbonImmutable;

/**
 * The encrypted server dumps (ADR 0114): pg-backup.sh on the host writes `<schema>-<date>-<time>.dump.enc` with a
 * `.hmac` next to it in its back-up directory; that directory is mounted read-only in the app (`BACKUP_DIR`). The app
 * only reads: it lists the files, opens one for the copy to Google Drive and computes a checksum. It never writes,
 * removes or decrypts there (the key is the old app's master key, which the app does not have).
 *
 * @phpstan-type ServerBackup array{name: string, schema: string, made_at: string, size: int, hmac: bool}
 */
final class ServerBackups
{
    /** Name of a dump: schema `aquatech` (old app) or `hub` (this app), stamp in the server's time (Europe/Amsterdam). */
    public const string NAME = '/^(aquatech|hub)-(\d{8})-(\d{6})\.dump\.enc$/';

    /** A newest back-up older than this is shown as a warning (the dump runs daily). */
    public const int STALE_HOURS = 36;

    public function __construct(private readonly ?string $directory = null) {}

    /** The directory, or an empty string when none is configured or it cannot be read. */
    public function directory(): string
    {
        $directory = $this->directory ?? config('filesystems.server_backups');
        if (! is_string($directory) || $directory === '' || ! is_dir($directory) || ! is_readable($directory)) {
            return '';
        }

        return rtrim($directory, '/');
    }

    /** Whether a back-up directory is configured at all (also when it cannot be read). */
    public function configured(): bool
    {
        $directory = $this->directory ?? config('filesystems.server_backups');

        return is_string($directory) && $directory !== '';
    }

    /**
     * Every dump, newest first (by the stamp in the name, then the schema).
     *
     * @return list<ServerBackup>
     */
    public function list(): array
    {
        $directory = $this->directory();
        if ($directory === '') {
            return [];
        }
        $items = [];
        foreach (scandir($directory) ?: [] as $name) {
            $made = self::madeAt($name);
            $path = $directory.'/'.$name;
            if ($made === null || ! is_file($path) || is_link($path)) {
                continue;
            }
            $items[] = [
                'name' => $name,
                'schema' => self::schemaOf($name),
                'made_at' => $made->toIso8601String(),
                'size' => (int) filesize($path),
                'hmac' => is_file($path.'.hmac') && ! is_link($path.'.hmac'),
            ];
        }
        usort($items, static fn (array $left, array $right): int => [$right['made_at'], $left['schema']] <=> [$left['made_at'], $right['schema']]);

        return $items;
    }

    /**
     * The newest dump, or null.
     *
     * @return ServerBackup|null
     */
    public function latest(): ?array
    {
        return $this->list()[0] ?? null;
    }

    /** The moment pg-backup.sh last finished well (its file `laatste-geslaagd`), or null. */
    public function lastSuccess(): ?CarbonImmutable
    {
        $directory = $this->directory();
        $file = $directory.'/laatste-geslaagd';
        if ($directory === '' || ! is_file($file) || is_link($file)) {
            return null;
        }
        $text = trim((string) file_get_contents($file, length: 64));
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $text) !== 1) {
            return null;
        }

        return CarbonImmutable::parse($text)->utc();
    }

    /** The full path of a dump or its `.hmac`, only for a valid name that exists as a plain file; else null. */
    public function path(string $name): ?string
    {
        $dump = str_ends_with($name, '.hmac') ? substr($name, 0, -5) : $name;
        $directory = $this->directory();
        if ($directory === '' || self::madeAt($dump) === null) {
            return null;
        }
        $path = $directory.'/'.$name;

        return is_file($path) && ! is_link($path) ? $path : null;
    }

    /** SHA-256 of a dump (streamed, never the whole file in memory), or null when it is not there. */
    public function sha256(string $name): ?string
    {
        $path = $this->path($name);
        if ($path === null) {
            return null;
        }
        $hash = hash_file('sha256', $path);

        return $hash === false ? null : $hash;
    }

    /** The moment in a dump name (server time Europe/Amsterdam, as UTC), or null when the name is not a dump. */
    public static function madeAt(string $name): ?CarbonImmutable
    {
        if (preg_match(self::NAME, $name, $match) !== 1) {
            return null;
        }
        $made = CarbonImmutable::createFromFormat('Ymd His', $match[2].' '.$match[3], 'Europe/Amsterdam');

        return $made === null ? null : $made->utc();
    }

    /** `aquatech` or `hub`; empty for anything else. */
    public static function schemaOf(string $name): string
    {
        return preg_match(self::NAME, $name, $match) === 1 ? $match[1] : '';
    }
}
