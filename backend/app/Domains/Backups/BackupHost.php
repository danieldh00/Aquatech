<?php

namespace App\Domains\Backups;

use Exception;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;

/**
 * The link with the host for back-ups, restoring and the restore test (ADR 0156, servertaken 0007 and 0009). The same
 * pattern as updating from the app (ADR 0147): the app has no Docker socket and no root, so it only writes small files
 * in `update/request/` and reads what the host wrote in `update/status/` (read-only here):
 *
 * - `back-up-schema.json`: the schedule (weekly full, daily incremental, chains kept, restore test).
 * - `back-up-aanvraag.json`: one request (back-up now, restore test now, full restore, open or close a source for
 *   restoring records). One at a time: a new request waits until the host picked up the previous one.
 * - `herstelbestanden/<uuid>.dump.enc` (+ `.hmac`): an uploaded backup or one fetched from Google Drive.
 * - status: `back-ups.json` (chains and the last run), `herstel.json` (last full restore), `herstelbron.json` (the
 *   source schema for restoring records).
 *
 * Nothing the host wrote is trusted (everything is cleaned) and the host trusts nothing in the request directory.
 *
 * @phpstan-type Schedule array{fullDay: int, fullTime: string, incrementalTime: string, keepChains: int, testEnabled: bool, testDay: int, testTime: string}
 * @phpstan-type Upload array{name: string, size: int, uploaded_at: string, hmac: bool, label: string}
 */
final class BackupHost
{
    /** The defaults of servertaak 0009: full on Sunday 02:00, incremental daily 02:00, four chains, test Sunday 04:30. */
    public const array DEFAULT_SCHEDULE = ['fullDay' => 0, 'fullTime' => '02:00', 'incrementalTime' => '02:00', 'keepChains' => 4, 'testEnabled' => true, 'testDay' => 0, 'testTime' => '04:30'];

    public const string CLOCK = '/^([01]\d|2[0-3]):[0-5]\d$/';

    /** A server dump as pg-backup.sh names it. */
    public const string DUMP_NAME = '/^hub-\d{8}-\d{6}\.dump\.enc$/';

    /** A backup in a physical chain: `<chain>/<stamp>-volledig|incrementeel`. */
    public const string CHAIN_NAME = '/^\d{8}-\d{6}\/\d{8}-\d{6}-(volledig|incrementeel)$/';

    /** An uploaded or fetched file: a uuid with the dump extension. */
    public const string FILE_NAME = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.dump\.enc$/';

    /** The host refuses larger files; the app refuses them first. */
    public const int MAX_UPLOAD_BYTES = 4 * 1024 * 1024 * 1024;

    /** An encrypted dump starts with the OpenSSL salt header. */
    public const string MAGIC = 'Salted__';

    /** Uploaded files the host removes after a day; the screen hides older ones too. */
    public const int UPLOAD_KEEP_HOURS = 24;

    public const array ACTIONS = ['back-up-nu', 'hersteltest-nu', 'terugzetten', 'bron-openen', 'bron-sluiten'];

    public const array SOURCES = ['server', 'bestand', 'keten'];

    private const int MAX_FILE_BYTES = 262144;

    /** A request the host has not picked up within this time no longer blocks a new one (path unit dead). */
    private const int REQUEST_STALE_SECONDS = 900;

    private const string FILES = 'herstelbestanden';

    public function __construct(private readonly ?string $statusDir = null, private readonly ?string $requestDir = null) {}

    /** Whether this server is set up for the link (both directories exist). */
    public function configured(): bool
    {
        return $this->status() !== '' && $this->request() !== '';
    }

    /**
     * The schedule as the host will use it: the stored values, each checked, otherwise the default.
     *
     * @return Schedule
     */
    public function schedule(): array
    {
        $raw = $this->read($this->request(), 'back-up-schema.json') ?? [];
        $day = static fn (mixed $value, int $default): int => is_int($value) && $value >= 0 && $value <= 6 ? $value : $default;
        $clock = static fn (mixed $value, string $default): string => is_string($value) && preg_match(self::CLOCK, $value) === 1 ? $value : $default;
        $keep = $raw['keepChains'] ?? null;

        return [
            'fullDay' => $day($raw['fullDay'] ?? null, self::DEFAULT_SCHEDULE['fullDay']),
            'fullTime' => $clock($raw['fullTime'] ?? null, self::DEFAULT_SCHEDULE['fullTime']),
            'incrementalTime' => $clock($raw['incrementalTime'] ?? null, self::DEFAULT_SCHEDULE['incrementalTime']),
            'keepChains' => is_int($keep) && $keep >= 1 && $keep <= 12 ? $keep : self::DEFAULT_SCHEDULE['keepChains'],
            'testEnabled' => ($raw['testEnabled'] ?? true) !== false,
            'testDay' => $day($raw['testDay'] ?? null, self::DEFAULT_SCHEDULE['testDay']),
            'testTime' => $clock($raw['testTime'] ?? null, self::DEFAULT_SCHEDULE['testTime']),
        ];
    }

    /**
     * Stores the schedule for the host (read at its next quarter-hour round).
     *
     * @param  Schedule  $schedule
     */
    public function saveSchedule(array $schedule): void
    {
        $this->write('back-up-schema.json', $schedule);
    }

    /**
     * The request the host has not picked up yet, or null.
     *
     * @return array{id: string, action: string, requested_at: string, by: string}|null
     */
    public function pending(): ?array
    {
        $raw = $this->read($this->request(), 'back-up-aanvraag.json');
        if ($raw === null) {
            return null;
        }
        $requested = self::stamp($raw['requested_at'] ?? '');
        if ($requested !== '' && strtotime($requested) < time() - self::REQUEST_STALE_SECONDS) {
            return null;
        }
        $action = self::text($raw['action'] ?? '', 30);

        return [
            'id' => self::text($raw['id'] ?? '', 36),
            'action' => in_array($action, self::ACTIONS, true) ? $action : '',
            'requested_at' => $requested,
            'by' => self::text($raw['by'] ?? '', 120),
        ];
    }

    /**
     * Puts one request ready for the host. Refused while another request waits (the host handles one at a time and the
     * file would be overwritten) or while a full restore runs.
     *
     * @param  array<string, string>  $fields  extra fields (kind, source, name, label)
     * @return array{id: string}|array{error: string}
     */
    public function ask(string $action, array $fields, string $byName): array
    {
        if (! $this->configured()) {
            return ['error' => 'not_configured'];
        }
        if ($this->pending() !== null) {
            return ['error' => 'busy'];
        }
        if (($this->restore()['state'] ?? '') === 'bezig') {
            return ['error' => 'restoring'];
        }
        $id = (string) Str::uuid();
        $this->write('back-up-aanvraag.json', [
            ...$fields,
            'id' => $id,
            'action' => $action,
            'requested_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'by' => mb_substr($byName, 0, 120),
        ]);

        return ['id' => $id];
    }

    /**
     * The physical chains and the last back-up run (back-ups.json).
     *
     * `space` is the free space of the host disk and the expected size of the next backups, as the host measured it
     * (Melding: TAK-0186); null on a host that does not report it yet.
     *
     * @return array{chains: list<array{id: string, backups: list<array{id: string, kind: string, made_at: string, size: int}>}>, last: array{state: string, message: string, kind: string, seconds: int, at: string}|null, space: array{free_mb: int, total_mb: int, next_full_mb: int, next_incremental_mb: int}|null, summarize_wal: bool, checked_at: string}
     */
    public function backups(): array
    {
        $raw = $this->read($this->status(), 'back-ups.json') ?? [];
        $chains = [];
        foreach (array_slice(is_array($raw['chains'] ?? null) ? $raw['chains'] : [], 0, 24) as $chain) {
            if (! is_array($chain) || ! is_string($chain['id'] ?? null) || preg_match('/^\d{8}-\d{6}$/', $chain['id']) !== 1) {
                continue;
            }
            $backups = [];
            foreach (array_slice(is_array($chain['backups'] ?? null) ? $chain['backups'] : [], 0, 60) as $backup) {
                if (! is_array($backup) || ! is_string($backup['id'] ?? null) || preg_match(self::CHAIN_NAME, $backup['id']) !== 1) {
                    continue;
                }
                $backups[] = [
                    'id' => $backup['id'],
                    'kind' => str_ends_with($backup['id'], '-volledig') ? 'volledig' : 'incrementeel',
                    'made_at' => self::stamp($backup['made_at'] ?? ''),
                    'size' => self::count($backup['size'] ?? 0),
                ];
            }
            $chains[] = ['id' => $chain['id'], 'backups' => $backups];
        }
        $last = is_array($raw['last'] ?? null) ? $raw['last'] : null;
        $space = is_array($raw['space'] ?? null) ? $raw['space'] : null;

        return [
            'chains' => $chains,
            'last' => $last === null ? null : [
                'state' => in_array($last['state'] ?? '', ['geslaagd', 'mislukt', 'overgeslagen'], true) ? (string) $last['state'] : 'mislukt',
                'message' => self::text($last['message'] ?? '', 400),
                'kind' => in_array($last['kind'] ?? '', ['volledig', 'incrementeel'], true) ? (string) $last['kind'] : '',
                'seconds' => self::count($last['seconds'] ?? 0),
                'at' => self::stamp($last['at'] ?? ''),
            ],
            'space' => $space === null || self::count($space['total_mb'] ?? 0) === 0 ? null : [
                'free_mb' => self::count($space['free_mb'] ?? 0),
                'total_mb' => self::count($space['total_mb'] ?? 0),
                'next_full_mb' => self::count($space['next_full_mb'] ?? 0),
                'next_incremental_mb' => self::count($space['next_incremental_mb'] ?? 0),
            ],
            'summarize_wal' => ($raw['summarize_wal'] ?? false) === true,
            'checked_at' => self::stamp($raw['checked_at'] ?? ''),
        ];
    }

    /** The fingerprint of the master key on the server (12 hex characters, servertaak 0009), or '' when it is not reported. */
    public function masterKeyFingerprint(): string
    {
        $fingerprint = ($this->read($this->status(), 'back-ups.json') ?? [])['master_key'] ?? '';

        return is_string($fingerprint) && preg_match('/^[0-9a-f]{12}$/', $fingerprint) === 1 ? $fingerprint : '';
    }

    /**
     * The WAL archive of a stack with its own database (wal.json of servertaak 0021, ADR 0165), or null on a host
     * without it (apps01: `sharedServerArchive`).
     *
     * @return array{archive_mode: string, failed_count: int, last_archived_at: string, last_failed_at: string, spool_files: int, spool_oldest_minutes: int, newest_shipped_at: string, newest_base: string, not_on_drive: int, not_on_drive_oldest_minutes: int, error: string, checked_at: string}|null
     */
    public function walArchive(): ?array
    {
        $raw = $this->read($this->status(), 'wal.json');
        if ($raw === null) {
            return null;
        }
        $base = self::text($raw['newest_base'] ?? '', 80);

        return [
            'archive_mode' => in_array($raw['archive_mode'] ?? '', ['on', 'off', 'always'], true) ? (string) $raw['archive_mode'] : '',
            'failed_count' => self::count($raw['failed_count'] ?? 0),
            'last_archived_at' => self::stamp($raw['last_archived_at'] ?? ''),
            'last_failed_at' => self::stamp($raw['last_failed_at'] ?? ''),
            'spool_files' => self::count($raw['spool_files'] ?? 0),
            'spool_oldest_minutes' => self::count($raw['spool_oldest_minutes'] ?? 0),
            'newest_shipped_at' => self::stamp($raw['newest_shipped_at'] ?? ''),
            'newest_base' => preg_match(CloudArchive::BASE, $base) === 1 ? $base : '',
            'not_on_drive' => self::count($raw['not_on_drive'] ?? 0),
            'not_on_drive_oldest_minutes' => self::count($raw['not_on_drive_oldest_minutes'] ?? 0),
            'error' => self::text($raw['error'] ?? '', 300),
            'checked_at' => self::stamp($raw['checked_at'] ?? ''),
        ];
    }

    /**
     * The WAL archive, nightly base backup and weekly point-in-time trial of the shared database server (apps01:
     * wal-archive.json and pitr-test.json, handed on by servertaak 0009), or null on a host without them.
     *
     * @return array{archiving: string, last_failed_at: string, last_base_at: string, checked_at: string, trial: array{state: string, message: string, finished_at: string}|null}|null
     */
    public function sharedServerArchive(): ?array
    {
        $raw = $this->read($this->status(), 'wal-archive.json');
        if ($raw === null) {
            return null;
        }
        $base = is_array($raw['lastBase'] ?? null) ? $raw['lastBase'] : [];
        $trial = $this->read($this->status(), 'pitr-test.json');

        return [
            'archiving' => self::text($raw['archiving'] ?? '', 20),
            'last_failed_at' => self::stamp($raw['lastFailedAt'] ?? ''),
            'last_base_at' => self::stamp($base['at'] ?? ''),
            'checked_at' => self::stamp($raw['updatedAt'] ?? ''),
            'trial' => $trial === null ? null : [
                'state' => self::text($trial['state'] ?? '', 20),
                'message' => self::text($trial['message'] ?? '', 300),
                'finished_at' => self::stamp($trial['finishedAt'] ?? ''),
            ],
        ];
    }

    /**
     * Tells the host which WAL files, base backups and nightly dumps are on Google Drive
     * (request/drive-gekopieerd.json, ADR 0165): servertaak 0021 removes a local WAL file or base backup only when it is
     * listed here and older than a day, servertaak 0010 keeps fewer than three dumps only when the older ones are listed
     * (Melding: TAK-0335). Quietly does nothing on a host without the request directory.
     *
     * @param  list<string>  $names
     */
    public function reportDriveCopy(array $names): void
    {
        if ($this->request() === '') {
            return;
        }
        $valid = array_values(array_filter($names, static fn (string $name): bool => CloudArchive::kindOf($name) !== null || preg_match(self::DUMP_NAME, $name) === 1));
        $this->write('drive-gekopieerd.json', ['names' => $valid, 'at' => now()->utc()->format('Y-m-d\TH:i:s\Z')]);
    }

    /**
     * The last full restore (herstel.json), or null when none ran.
     *
     * @return array{state: string, step: string, request_id: string, source: string, backup: string, started_at: string, finished_at: string, message: string, safety_backup: string, previous_schema: string, steps: list<array{name: string, seconds: int, ok: bool}>}|null
     */
    public function restore(): ?array
    {
        $raw = $this->read($this->status(), 'herstel.json');
        if ($raw === null) {
            return null;
        }
        $state = self::text($raw['state'] ?? '', 20);
        $safety = self::text($raw['safety_backup'] ?? '', 80);
        $previous = self::text($raw['previous_schema'] ?? '', 63);

        return [
            'state' => in_array($state, ['bezig', 'geslaagd', 'mislukt', 'geweigerd'], true) ? $state : 'mislukt',
            'step' => self::text($raw['step'] ?? '', 40),
            'request_id' => self::text($raw['request_id'] ?? '', 36),
            'source' => in_array($raw['source'] ?? '', self::SOURCES, true) ? (string) $raw['source'] : '',
            'backup' => self::text($raw['backup'] ?? '', 120),
            'started_at' => self::stamp($raw['started_at'] ?? ''),
            'finished_at' => self::stamp($raw['finished_at'] ?? ''),
            'message' => self::text($raw['message'] ?? '', 400),
            'safety_backup' => preg_match(self::DUMP_NAME, $safety) === 1 ? $safety : '',
            'previous_schema' => preg_match('/^hub_voor_herstel_\d{8}_\d{6}$/', $previous) === 1 ? $previous : '',
            'steps' => self::steps($raw['steps'] ?? null),
        ];
    }

    /**
     * The source schema for restoring records (herstelbron.json): open only while the host says so and not expired.
     *
     * @return array{state: string, backup: string, opened_at: string, expires_at: string, message: string, note: string}
     */
    public function source(): array
    {
        $raw = $this->read($this->status(), 'herstelbron.json') ?? [];
        $state = self::text($raw['state'] ?? '', 20);
        $expires = self::stamp($raw['expires_at'] ?? '');
        if ($state === 'open' && ($expires === '' || strtotime($expires) <= time() || ($raw['schema'] ?? '') !== RecordRestore::SOURCE_SCHEMA)) {
            $state = 'dicht';
        }

        return [
            'state' => in_array($state, ['bezig', 'open', 'mislukt', 'dicht'], true) ? $state : 'dicht',
            'backup' => self::text($raw['backup'] ?? '', 120),
            'opened_at' => self::stamp($raw['opened_at'] ?? ''),
            'expires_at' => $state === 'open' ? $expires : '',
            'message' => self::text($raw['message'] ?? '', 400),
            'note' => self::text($raw['note'] ?? '', 400),
        ];
    }

    /** The directory for uploaded and fetched backups (made by the host), or an empty string. */
    public function filesDirectory(): string
    {
        $request = $this->request();
        $path = $request === '' ? '' : $request.'/'.self::FILES;

        return $path !== '' && is_dir($path) && ! is_link($path) ? $path : '';
    }

    /**
     * The uploaded and fetched backups ready for a restore, newest first. A file still being uploaded (`.deel`) is
     * not listed.
     *
     * @return list<Upload>
     */
    public function uploads(): array
    {
        $directory = $this->filesDirectory();
        if ($directory === '') {
            return [];
        }
        $files = [];
        foreach ((array) glob($directory.'/*.dump.enc') as $path) {
            $name = basename((string) $path);
            if (preg_match(self::FILE_NAME, $name) !== 1 || is_link((string) $path)) {
                continue;
            }
            $mtime = (int) filemtime((string) $path);
            if ($mtime < time() - self::UPLOAD_KEEP_HOURS * 3600) {
                continue;
            }
            $label = is_file($path.'.naam') && ! is_link($path.'.naam') ? self::text((string) file_get_contents($path.'.naam', false, null, 0, 200), 120) : '';
            $files[] = ['name' => $name, 'size' => (int) filesize((string) $path), 'uploaded_at' => gmdate('Y-m-d\TH:i:s\Z', $mtime), 'hmac' => is_file($path.'.hmac'), 'label' => $label];
        }
        usort($files, static fn (array $left, array $right): int => strcmp($right['uploaded_at'], $left['uploaded_at']));

        return $files;
    }

    /**
     * One upload by name, or null.
     *
     * @return Upload|null
     */
    public function upload(string $name): ?array
    {
        foreach ($this->uploads() as $upload) {
            if ($upload['name'] === $name) {
                return $upload;
            }
        }

        return null;
    }

    /** Removes an uploaded file with its companions; false when it was unknown. */
    public function removeUpload(string $name): bool
    {
        $directory = $this->filesDirectory();
        if ($directory === '' || preg_match(self::FILE_NAME, $name) !== 1 || ! is_file($directory.'/'.$name)) {
            return false;
        }
        File::delete([$directory.'/'.$name, $directory.'/'.$name.'.hmac', $directory.'/'.$name.'.naam']);

        return true;
    }

    /**
     * Steps of a host run: name, seconds and whether it went well.
     *
     * @return list<array{name: string, seconds: int, ok: bool}>
     */
    public static function steps(mixed $raw): array
    {
        $steps = [];
        foreach (array_slice(is_array($raw) ? $raw : [], 0, 20) as $step) {
            if (is_array($step)) {
                $steps[] = ['name' => self::text($step['name'] ?? '', 80), 'seconds' => self::count($step['seconds'] ?? 0), 'ok' => ($step['ok'] ?? false) === true];
            }
        }

        return $steps;
    }

    /** A plain string with control characters removed, cut at `$max` characters. */
    public static function text(mixed $value, int $max): string
    {
        return is_string($value) ? mb_substr(trim((string) preg_replace('/[\x00-\x1f\x7f]/u', ' ', $value)), 0, $max) : '';
    }

    /** An ISO timestamp as the host writes it, or an empty string. */
    public static function stamp(mixed $value): string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $value) === 1 ? $value : '';
    }

    public static function count(mixed $value): int
    {
        return is_int($value) && $value >= 0 ? $value : 0;
    }

    private function status(): string
    {
        return $this->directory($this->statusDir ?? config('filesystems.update_status'));
    }

    private function request(): string
    {
        return $this->directory($this->requestDir ?? config('filesystems.update_request'));
    }

    private function directory(mixed $path): string
    {
        return is_string($path) && $path !== '' && is_dir($path) && ! is_link($path) ? rtrim($path, '/') : '';
    }

    /**
     * A small JSON object from a shared directory. A symlink, a huge or a broken file counts as absent.
     *
     * @return array<string, mixed>|null
     */
    private function read(string $directory, string $name): ?array
    {
        $path = $directory.'/'.$name;
        if ($directory === '' || is_link($path) || ! is_file($path) || (int) filesize($path) > self::MAX_FILE_BYTES) {
            return null;
        }
        try {
            $parsed = json_decode((string) file_get_contents($path), true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException|Exception) {
            return null;
        }
        if (! is_array($parsed) || array_is_list($parsed)) {
            return null;
        }

        /** @var array<string, mixed> $parsed */
        return $parsed;
    }

    /**
     * Writes a file in the request directory in one go (temporary file, then rename), so the host never reads half a
     * file.
     *
     * @param  array<string, mixed>  $value
     */
    private function write(string $name, array $value): void
    {
        $directory = $this->request();
        if ($directory === '') {
            throw new RuntimeException('De koppeling met de server is niet ingericht.');
        }
        $temporary = $directory.'/.'.$name.'.'.bin2hex(random_bytes(6)).'.tmp';
        file_put_contents($temporary, json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        chmod($temporary, 0640);
        if (! rename($temporary, $directory.'/'.$name)) {
            File::delete($temporary);

            throw new RuntimeException('Kon '.$name.' niet schrijven.');
        }
    }
}
