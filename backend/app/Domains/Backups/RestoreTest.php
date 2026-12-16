<?php

namespace App\Domains\Backups;

/**
 * The weekly restore test of the newest server dump (ADR 0114, servertaak 0007). The host script restores the dump
 * into a throw-away database without network, compares tables, migrations and row counts with production, runs a
 * small app check on the restored data and writes `hersteltest.json` next to the dumps. The app only reads that file
 * (the directory is mounted read-only) and cleans every field: it never starts a test and never trusts the content.
 *
 * @phpstan-type RestoreRun array{state: string, started_at: string, finished_at: string, backup_name: string, backup_at: string, message: string, checks: list<array{name: string, ok: bool}>, tables: array{backup: int, production: int}, migrations: array{backup: int, production: int}}
 */
final class RestoreTest
{
    /** The file written by servertaak 0007 in the back-up directory. */
    public const string FILE = 'hersteltest.json';

    /** The test runs weekly; a result older than this is overdue. */
    public const int MAX_AGE_DAYS = 9;

    /** A run still `bezig` after this many hours was killed (the test takes minutes). */
    public const int MAX_RUNNING_HOURS = 3;

    /** The only states the script writes; anything else counts as `mislukt`. */
    private const array STATES = ['bezig', 'geslaagd', 'waarschuwing', 'mislukt'];

    public function __construct(private readonly ServerBackups $backups) {}

    /**
     * The last run, or null when the test never ran (or the file cannot be read).
     *
     * @return RestoreRun|null
     */
    public function last(): ?array
    {
        $directory = $this->backups->directory();
        $path = $directory.'/'.self::FILE;
        if ($directory === '' || ! is_file($path) || is_link($path) || filesize($path) > 65536) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data)) {
            return null;
        }
        $run = is_array($data['run'] ?? null) ? $data['run'] : $data;
        $state = self::text($run['state'] ?? '', 20);
        $checks = [];
        foreach (is_array($run['checks'] ?? null) ? array_slice($run['checks'], 0, 20) : [] as $check) {
            if (is_array($check)) {
                $checks[] = ['name' => self::text($check['name'] ?? '', 120), 'ok' => ($check['ok'] ?? false) === true];
            }
        }
        $tables = is_array($run['tables'] ?? null) ? $run['tables'] : [];
        $migrations = is_array($run['migrations'] ?? null) ? $run['migrations'] : [];

        return [
            'state' => in_array($state, self::STATES, true) ? $state : 'mislukt',
            'started_at' => self::stamp($run['started_at'] ?? ''),
            'finished_at' => self::stamp($run['finished_at'] ?? ''),
            'backup_name' => self::text($run['backup_name'] ?? '', 80),
            'backup_at' => self::stamp($run['backup_at'] ?? ''),
            'message' => self::text($run['message'] ?? '', 400),
            'checks' => $checks,
            'tables' => ['backup' => self::count($tables['backup'] ?? 0), 'production' => self::count($tables['production'] ?? 0)],
            'migrations' => ['backup' => self::count($migrations['backup'] ?? 0), 'production' => self::count($migrations['production'] ?? 0)],
        ];
    }

    /** A plain string with control characters removed, cut at `$max` characters. */
    private static function text(mixed $value, int $max): string
    {
        return is_string($value) ? mb_substr((string) preg_replace('/[\x00-\x1f\x7f]/u', ' ', $value), 0, $max) : '';
    }

    /** An ISO timestamp as the script writes it, or an empty string. */
    private static function stamp(mixed $value): string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $value) === 1 ? $value : '';
    }

    private static function count(mixed $value): int
    {
        return is_int($value) && $value >= 0 ? $value : 0;
    }
}
