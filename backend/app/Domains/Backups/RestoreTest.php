<?php

namespace App\Domains\Backups;

/**
 * The weekly restore test (ADR 0114, 0156, servertaak 0007). The host restores the newest backup into a complete,
 * separate system (database, app, web, queue and scheduler in their own containers on an isolated network without
 * internet), times every step from blank to healthy, runs smoke checks, compares tables, migrations and row counts
 * with production and writes `hersteltest.json` next to the dumps, with the last 52 runs as history. The app only reads
 * that file (the directory is mounted read-only) and cleans every field. Starting a test goes through BackupHost.
 *
 * @phpstan-type RestoreStep array{name: string, seconds: int, ok: bool}
 * @phpstan-type RestoreRun array{state: string, trigger: string, kind: string, started_at: string, finished_at: string, backup_name: string, backup_at: string, message: string, total_seconds: int, steps: list<RestoreStep>, checks: list<array{name: string, ok: bool}>, tables: array{backup: int, production: int}, migrations: array{backup: int, production: int}}
 */
final class RestoreTest
{
    /** The file written by servertaak 0007 in the back-up directory. */
    public const string FILE = 'hersteltest.json';

    /** The test runs weekly; a result older than this is overdue. */
    public const int MAX_AGE_DAYS = 9;

    /** A run still `bezig` after this many hours was killed (the test takes minutes). */
    public const int MAX_RUNNING_HOURS = 3;

    /** The only states the script writes; anything else counts as `mislukt`. `overgeslagen` = too little free memory. */
    public const array STATES = ['bezig', 'geslaagd', 'waarschuwing', 'mislukt', 'overgeslagen'];

    /** The history holds at most this many runs (a year of weekly tests). */
    public const int MAX_HISTORY = 52;

    private const int MAX_FILE_BYTES = 524288;

    public function __construct(private readonly ServerBackups $backups) {}

    /**
     * The last run, or null when the test never ran (or the file cannot be read).
     *
     * @return RestoreRun|null
     */
    public function last(): ?array
    {
        $data = $this->file();
        if ($data === null) {
            return null;
        }

        return self::clean(is_array($data['run'] ?? null) ? $data['run'] : $data);
    }

    /**
     * Earlier runs, newest first (without the last one when it is the same run).
     *
     * @return list<RestoreRun>
     */
    public function history(): array
    {
        $data = $this->file();
        $runs = [];
        foreach (array_slice(is_array($data['history'] ?? null) ? $data['history'] : [], 0, self::MAX_HISTORY) as $run) {
            if (is_array($run)) {
                $runs[] = self::clean($run);
            }
        }

        return $runs;
    }

    /**
     * The file as written by the host, or null when absent, a symlink, too big or not JSON.
     *
     * @return array<array-key, mixed>|null
     */
    private function file(): ?array
    {
        $directory = $this->backups->directory();
        $path = $directory.'/'.self::FILE;
        if ($directory === '' || ! is_file($path) || is_link($path) || filesize($path) > self::MAX_FILE_BYTES) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : null;
    }

    /**
     * One run with every field checked.
     *
     * @param  array<array-key, mixed>  $run
     * @return RestoreRun
     */
    private static function clean(array $run): array
    {
        $state = self::text($run['state'] ?? '', 20);
        $checks = [];
        foreach (is_array($run['checks'] ?? null) ? array_slice($run['checks'], 0, 30) : [] as $check) {
            if (is_array($check)) {
                $checks[] = ['name' => self::text($check['name'] ?? '', 120), 'ok' => ($check['ok'] ?? false) === true];
            }
        }
        $tables = is_array($run['tables'] ?? null) ? $run['tables'] : [];
        $migrations = is_array($run['migrations'] ?? null) ? $run['migrations'] : [];
        $trigger = $run['trigger'] ?? '';
        $kind = $run['kind'] ?? '';

        return [
            'state' => in_array($state, self::STATES, true) ? $state : 'mislukt',
            'trigger' => in_array($trigger, ['gepland', 'handmatig'], true) ? $trigger : '',
            'kind' => in_array($kind, ['keten', 'dump'], true) ? $kind : '',
            'started_at' => self::stamp($run['started_at'] ?? ''),
            'finished_at' => self::stamp($run['finished_at'] ?? ''),
            'backup_name' => self::text($run['backup_name'] ?? '', 120),
            'backup_at' => self::stamp($run['backup_at'] ?? ''),
            'message' => self::text($run['message'] ?? '', 400),
            'total_seconds' => self::count($run['total_seconds'] ?? 0),
            'steps' => BackupHost::steps($run['steps'] ?? null),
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
