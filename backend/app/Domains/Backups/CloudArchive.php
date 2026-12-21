<?php

namespace App\Domains\Backups;

use Carbon\CarbonImmutable;

/**
 * WAL files and base backups of a stack with its own database (ADR 0165, servertaak 0021). The host encrypts each
 * finished WAL file into `<BACKUP_DIR>/wal/wal-<segment>.gz.enc` and links the newest weekly full backup into
 * `<BACKUP_DIR>/base/base-<date>-<time>-<first segment>.tar.enc`, each with a `.hmac`. The app only reads them: the
 * Drive copy uploads them (DriveArchiveCopy) and the pull API hands them to the restore test on the home Proxmox.
 * The name of a base backup holds the first WAL segment it needs, so the WAL files for a replay follow from the names.
 *
 * @phpstan-type ArchiveFile array{name: string, kind: 'wal'|'base', size: int, made_at: string}
 */
final class CloudArchive
{
    /** A WAL file: a segment (group 1), a backup label or a timeline history file. */
    public const string WAL = '/^wal-(?:([0-9A-F]{24})(?:\.[0-9A-F]{8}\.backup)?|[0-9A-F]{8}\.history)\.gz\.enc$/';

    public const string BASE = '/^base-(\d{8})-(\d{6})-([0-9A-F]{24})\.tar\.enc$/';

    public const array KINDS = ['wal', 'base'];

    public function __construct(private readonly ServerBackups $backups) {}

    /** `wal`, `base` or null for any other name (a `.hmac` counts as its file). */
    public static function kindOf(string $name): ?string
    {
        $file = str_ends_with($name, '.hmac') ? substr($name, 0, -5) : $name;
        if (preg_match(self::WAL, $file) === 1) {
            return 'wal';
        }

        return preg_match(self::BASE, $file) === 1 ? 'base' : null;
    }

    /** The first WAL segment a base backup needs, from its name; null for anything else. */
    public static function startSegment(string $baseName): ?string
    {
        return preg_match(self::BASE, $baseName, $match) === 1 ? $match[3] : null;
    }

    /** The moment in a base backup name (server time Europe/Amsterdam, as UTC), or null. */
    public static function baseMadeAt(string $baseName): ?CarbonImmutable
    {
        if (preg_match(self::BASE, $baseName, $match) !== 1) {
            return null;
        }
        $made = CarbonImmutable::createFromFormat('Ymd His', $match[1].' '.$match[2], 'Europe/Amsterdam');

        return $made === null ? null : $made->utc();
    }

    /** The segment of a WAL file name; an empty string for a history file (always needed for a replay). */
    public static function walSegment(string $walName): string
    {
        return preg_match(self::WAL, $walName, $match) === 1 ? ($match[1] ?? '') : '';
    }

    /**
     * The WAL names a replay from the base backup starting at <segment> needs: every segment from it onwards and
     * every history file, in order.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    public static function walFrom(array $names, string $segment): array
    {
        $needed = array_values(array_filter(array_unique($names), static function (string $name) use ($segment): bool {
            if (self::kindOf($name) !== 'wal' || str_ends_with($name, '.hmac')) {
                return false;
            }
            $own = self::walSegment($name);

            return $own === '' || strcmp($own, $segment) >= 0;
        }));
        sort($needed, SORT_STRING);

        return $needed;
    }

    /**
     * The files of one kind in the mirror, oldest first by name.
     *
     * @param  'wal'|'base'  $kind
     * @return list<ArchiveFile>
     */
    public function list(string $kind): array
    {
        $directory = $this->directory($kind);
        if ($directory === '') {
            return [];
        }
        $files = [];
        foreach (scandir($directory) ?: [] as $name) {
            $path = $directory.'/'.$name;
            if (self::kindOf($name) !== $kind || str_ends_with($name, '.hmac') || ! is_file($path) || is_link($path)) {
                continue;
            }
            $made = $kind === 'base' ? self::baseMadeAt($name) : CarbonImmutable::createFromTimestamp((int) filemtime($path));
            $files[] = ['name' => $name, 'kind' => $kind, 'size' => (int) filesize($path), 'made_at' => $made?->utc()->toIso8601String() ?? ''];
        }
        usort($files, static fn (array $left, array $right): int => strcmp($left['name'], $right['name']));

        return $files;
    }

    /** The full path of a WAL file, base backup or its `.hmac`, only for a valid name that exists as a plain file. */
    public function path(string $name): ?string
    {
        $kind = self::kindOf($name);
        if ($kind === null) {
            return null;
        }
        $directory = $this->directory($kind);
        $path = $directory.'/'.$name;

        return $directory !== '' && is_file($path) && ! is_link($path) ? $path : null;
    }

    /** The mirror subdirectory of a kind, or an empty string when it is not there. */
    private function directory(string $kind): string
    {
        $root = $this->backups->directory();
        $directory = $root.'/'.$kind;

        return $root !== '' && is_dir($directory) && ! is_link($directory) && is_readable($directory) ? $directory : '';
    }
}
