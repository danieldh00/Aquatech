<?php

namespace App\Domains\Backups;

/**
 * The disk usage of the server (servertaak 0008): the host script writes `schijf.json` next to the dumps with the free
 * percentage and the size of the main users (Docker, the new stack, the old app's back-ups, WAL and database, logs).
 * The app only reads that file (the directory is mounted read-only) and cleans every field.
 *
 * @phpstan-type DiskPart array{name: string, mb: int}
 * @phpstan-type Disk array{checked_at: string, free_pct: int|null, total_mb: int, used_mb: int, images: int, parts: list<DiskPart>}
 */
final class DiskUsage
{
    /** The file written by servertaak 0008 in the back-up directory. */
    public const string FILE = 'schijf.json';

    public function __construct(private readonly ServerBackups $backups) {}

    /**
     * The last report, or null when the task never ran (or the file cannot be read).
     *
     * @return Disk|null
     */
    public function last(): ?array
    {
        $directory = $this->backups->directory();
        $path = $directory.'/'.self::FILE;
        if ($directory === '' || ! is_file($path) || is_link($path) || filesize($path) > 16384) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data)) {
            return null;
        }
        $parts = [];
        foreach (is_array($data['parts'] ?? null) ? array_slice($data['parts'], 0, 12) : [] as $part) {
            if (is_array($part) && is_string($part['name'] ?? null)) {
                $parts[] = ['name' => mb_substr((string) preg_replace('/[\x00-\x1f\x7f]/u', ' ', $part['name']), 0, 80), 'mb' => self::count($part['mb'] ?? 0)];
            }
        }
        $free = $data['free_pct'] ?? null;
        $stamp = $data['checked_at'] ?? '';

        return [
            'checked_at' => is_string($stamp) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $stamp) === 1 ? $stamp : '',
            'free_pct' => is_int($free) && $free >= 0 && $free <= 100 ? $free : null,
            'total_mb' => self::count($data['total_mb'] ?? 0),
            'used_mb' => self::count($data['used_mb'] ?? 0),
            'images' => self::count($data['images'] ?? 0),
            'parts' => $parts,
        ];
    }

    private static function count(mixed $value): int
    {
        return is_int($value) && $value >= 0 ? $value : 0;
    }
}
