<?php

namespace App\Domains\Backups;

use App\Domains\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The settings of the copy to Google Drive (ADR 0115), all internal (only through /api/admin/backups):
 * `backupDrive` (on/off, own Google app, folder, how many days to keep on Drive), `backupDriveSecrets` (client secret
 * and refresh token, encrypted with the app key; never in an answer, log or audit), `backupDriveState` (folder,
 * account, what is on Drive, the last events) and `backupDriveCheck` (schedule and last 12 runs of the check of the
 * Drive copy). As in hub/backend/src/platform/drive-backup.js and drive-restore-test.js.
 *
 * @phpstan-type DriveConfig array{enabled: bool, client_id: string, redirect_uri: string, folder_name: string, keep_days: int}
 * @phpstan-type DriveUpload array{name: string, drive_id: string, size: int, at: string}
 * @phpstan-type DriveEvent array{at: string, ok: bool, kind: string, message: string, source: string}
 * @phpstan-type DriveState array{folder_id: string, folder_name: string, account: string, uploaded: list<DriveUpload>, events: list<DriveEvent>, last_ok_at: string, last_fail_at: string, needs_reconnect: bool, connected_at: string, connected_by: string, redirect_changed: bool}
 * @phpstan-type CheckFile array{name: string, size: int, drive_size: int, local: bool, match: bool|null, message: string}
 * @phpstan-type CheckRun array{state: string, trigger: string, started_at: string, finished_at: string, files: list<CheckFile>, message: string}
 * @phpstan-type CheckConfig array{enabled: bool, day: int, time: string, runs: list<CheckRun>}
 */
final class DriveSettings
{
    public const string CONFIG = 'backupDrive';

    public const string SECRETS = 'backupDriveSecrets';

    public const string STATE = 'backupDriveState';

    public const string CHECK = 'backupDriveCheck';

    /** The return page in the SPA after signing in at Google; it hands code and state to the API. */
    public const string CALLBACK_PATH = '/app/beheer/koppelingen/google-drive/terug';

    public const string DEFAULT_FOLDER = 'AquaTech back-ups';

    public const int DEFAULT_KEEP_DAYS = 14;

    public const int MAX_EVENTS = 40;

    public const int MAX_UPLOADED = 400;

    public const int MAX_RUNS = 12;

    public const array STATES = ['geslaagd', 'waarschuwing', 'mislukt', 'bezig'];

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return DriveConfig
     */
    public function config(): array
    {
        return self::cleanConfig($this->current()->array(self::CONFIG));
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function saveConfig(array $values): void
    {
        $this->settings->set(self::CONFIG, self::cleanConfig([...$this->config(), ...$values]));
    }

    /**
     * @return DriveState
     */
    public function state(): array
    {
        return self::cleanState($this->current()->array(self::STATE));
    }

    /**
     * Stores part of the state; the rest stays.
     *
     * @param  array<array-key, mixed>  $patch
     * @return DriveState
     */
    public function saveState(array $patch): array
    {
        $next = self::cleanState([...$this->state(), ...$patch]);
        $this->settings->set(self::STATE, $next);

        return $next;
    }

    /** Adds an event to the log (newest first, at most 40); an upload or test also sets the last success or failure. */
    public function record(bool $ok, string $kind, string $message, string $source = 'automatisch'): void
    {
        $at = CarbonImmutable::now()->toIso8601String();
        $state = $this->state();
        $patch = ['events' => array_slice([['at' => $at, 'ok' => $ok, 'kind' => $kind, 'message' => $message, 'source' => $source], ...$state['events']], 0, self::MAX_EVENTS)];
        if (in_array($kind, ['upload', 'test'], true)) {
            $patch[$ok ? 'last_ok_at' : 'last_fail_at'] = $at;
        }
        $this->saveState($patch);
    }

    /**
     * @return CheckConfig
     */
    public function check(): array
    {
        return self::cleanCheck($this->current()->array(self::CHECK));
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function saveCheck(array $values): void
    {
        $this->settings->set(self::CHECK, self::cleanCheck([...$this->check(), ...$values]));
    }

    public function clientSecret(): string
    {
        return $this->secret('client_secret');
    }

    public function refreshToken(): string
    {
        return $this->secret('refresh_token');
    }

    public function setClientSecret(#[\SensitiveParameter] string $secret): void
    {
        $this->storeSecret('client_secret', $secret);
    }

    public function setRefreshToken(#[\SensitiveParameter] string $token): void
    {
        $this->storeSecret('refresh_token', $token);
    }

    /** Whether the own Google app is filled in (client id and secret; the redirect URI has a default). */
    public function configured(): bool
    {
        return $this->config()['client_id'] !== '' && $this->clientSecret() !== '' && $this->redirectUri() !== '';
    }

    public function connected(): bool
    {
        return $this->refreshToken() !== '';
    }

    /** The redirect URI that counts: the own one, else the public address of the app + the return page. */
    public function redirectUri(): string
    {
        $own = $this->config()['redirect_uri'];

        return $own !== '' ? $own : $this->defaultRedirectUri();
    }

    /** The redirect URI that follows from the public address of the app; empty without one. */
    public function defaultRedirectUri(): string
    {
        $parts = parse_url($this->settings->string('appPublicUrl'));
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        return self::cleanRedirect($parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').self::CALLBACK_PATH);
    }

    /**
     * Takes the Drive settings of the old app over (ADR 0085, 0115), only when nothing is set here yet. The refresh
     * token stays valid (Google does not tie it to the redirect URI); the redirect URI of the old app pointed at its own
     * API, so the screen asks to add the new one at Google before connecting again. Gives the outcome per old key.
     *
     * @param  array<string, mixed>  $old  old key => value (secrets in plain text)
     * @return array<string, string> old key => outcome
     */
    public function takeOver(array $old, bool $dryRun): array
    {
        $keys = ['backupKeepDays', 'backupDrive', 'backupDriveClientSecret', 'backupDriveRefreshToken', 'backupDriveState', 'driveRestoreTest'];
        $present = array_values(array_filter($keys, static fn (string $key): bool => array_key_exists($key, $old)));
        if ($present === []) {
            return [];
        }
        if ($this->settings->isStored(self::CONFIG)) {
            return array_fill_keys($present, 'al ingesteld');
        }
        $drive = is_array($old['backupDrive'] ?? null) ? $old['backupDrive'] : [];
        $state = is_array($old['backupDriveState'] ?? null) ? $old['backupDriveState'] : [];
        $check = is_array($old['driveRestoreTest'] ?? null) ? $old['driveRestoreTest'] : [];
        $keep = $old['backupKeepDays'] ?? null;
        $oldRedirect = is_string($drive['redirectUri'] ?? null) ? $drive['redirectUri'] : '';
        if (! $dryRun) {
            $this->settings->set(self::CONFIG, self::cleanConfig([
                'enabled' => ($drive['enabled'] ?? false) === true,
                'client_id' => $drive['clientId'] ?? '',
                'redirect_uri' => $oldRedirect,
                'folder_name' => $drive['folderName'] ?? '',
                'keep_days' => is_int($keep) && $keep >= 1 ? $keep : self::DEFAULT_KEEP_DAYS,
            ]));
            foreach (['backupDriveClientSecret' => 'client_secret', 'backupDriveRefreshToken' => 'refresh_token'] as $oldKey => $name) {
                if (is_string($old[$oldKey] ?? null) && $old[$oldKey] !== '') {
                    $this->storeSecret($name, $old[$oldKey]);
                }
            }
            $this->settings->set(self::STATE, self::cleanState([
                'folder_id' => $state['folderId'] ?? '',
                'folder_name' => $state['folderName'] ?? '',
                'account' => $state['account'] ?? '',
                'needs_reconnect' => ($state['needsReconnect'] ?? false) === true,
                'redirect_changed' => $oldRedirect !== '' && self::cleanRedirect($oldRedirect) === '',
                'events' => [['at' => CarbonImmutable::now()->toIso8601String(), 'ok' => true, 'kind' => 'overname', 'message' => 'Instellingen overgenomen uit de oude app', 'source' => 'automatisch']],
            ]));
            if ($check !== []) {
                $this->settings->set(self::CHECK, self::cleanCheck(['enabled' => $check['enabled'] ?? true, 'day' => $check['day'] ?? 0, 'time' => $check['time'] ?? '04:30']));
            }
        }

        return array_fill_keys($present, 'overgenomen');
    }

    /** A redirect URI: https, without credentials, query or fragment, ending on the return page of the SPA; else empty. */
    public static function cleanRedirect(mixed $value): string
    {
        if (! is_string($value) || $value === '' || strlen($value) > 300) {
            return '';
        }
        $parts = parse_url(trim($value));
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return '';
        }
        $path = $parts['path'] ?? '';
        if (! str_ends_with($path, self::CALLBACK_PATH)) {
            return '';
        }

        return 'https://'.strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '').$path;
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return DriveConfig
     */
    public static function cleanConfig(array $raw): array
    {
        $keep = $raw['keep_days'] ?? null;
        $folder = self::text($raw['folder_name'] ?? null, 100);

        return [
            'enabled' => ($raw['enabled'] ?? false) === true,
            'client_id' => (string) preg_replace('/[^\w.:@-]/', '', self::text($raw['client_id'] ?? null, 200)),
            'redirect_uri' => self::cleanRedirect($raw['redirect_uri'] ?? null),
            'folder_name' => $folder !== '' ? $folder : self::DEFAULT_FOLDER,
            'keep_days' => is_int($keep) && $keep >= 1 && $keep <= 365 ? $keep : self::DEFAULT_KEEP_DAYS,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return DriveState
     */
    public static function cleanState(array $raw): array
    {
        $uploaded = [];
        foreach (is_array($raw['uploaded'] ?? null) ? $raw['uploaded'] : [] as $entry) {
            if (! is_array($entry) || ! is_string($entry['name'] ?? null) || ServerBackups::madeAt($entry['name']) === null) {
                continue;
            }
            $size = $entry['size'] ?? 0;
            $uploaded[] = ['name' => $entry['name'], 'drive_id' => self::id($entry['drive_id'] ?? null), 'size' => is_int($size) && $size > 0 ? $size : 0, 'at' => self::time($entry['at'] ?? null)];
        }
        $events = [];
        foreach (is_array($raw['events'] ?? null) ? $raw['events'] : [] as $entry) {
            if (is_array($entry)) {
                $events[] = [
                    'at' => self::time($entry['at'] ?? null), 'ok' => ($entry['ok'] ?? false) === true, 'kind' => self::text($entry['kind'] ?? null, 30),
                    'message' => self::text($entry['message'] ?? null, 300), 'source' => self::text($entry['source'] ?? null, 40),
                ];
            }
        }

        return [
            'folder_id' => self::id($raw['folder_id'] ?? null),
            'folder_name' => self::text($raw['folder_name'] ?? null, 100),
            'account' => self::text($raw['account'] ?? null, 200),
            'uploaded' => array_slice($uploaded, 0, self::MAX_UPLOADED),
            'events' => array_slice($events, 0, self::MAX_EVENTS),
            'last_ok_at' => self::time($raw['last_ok_at'] ?? null),
            'last_fail_at' => self::time($raw['last_fail_at'] ?? null),
            'needs_reconnect' => ($raw['needs_reconnect'] ?? false) === true,
            'connected_at' => self::time($raw['connected_at'] ?? null),
            'connected_by' => self::text($raw['connected_by'] ?? null, 120),
            'redirect_changed' => ($raw['redirect_changed'] ?? false) === true,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return CheckConfig
     */
    public static function cleanCheck(array $raw): array
    {
        $day = $raw['day'] ?? null;
        $time = $raw['time'] ?? null;
        $runs = [];
        foreach (is_array($raw['runs'] ?? null) ? $raw['runs'] : [] as $run) {
            if (! is_array($run) || ! in_array($run['state'] ?? null, self::STATES, true) || self::time($run['started_at'] ?? null) === '') {
                continue;
            }
            $files = [];
            foreach (is_array($run['files'] ?? null) ? $run['files'] : [] as $file) {
                if (! is_array($file) || ! is_string($file['name'] ?? null) || ServerBackups::madeAt($file['name']) === null) {
                    continue;
                }
                $size = $file['size'] ?? 0;
                $driveSize = $file['drive_size'] ?? 0;
                $match = $file['match'] ?? null;
                $files[] = [
                    'name' => $file['name'], 'size' => is_int($size) && $size > 0 ? $size : 0, 'drive_size' => is_int($driveSize) && $driveSize > 0 ? $driveSize : 0,
                    'local' => ($file['local'] ?? false) === true, 'match' => is_bool($match) ? $match : null, 'message' => self::text($file['message'] ?? null, 300),
                ];
            }
            $runs[] = [
                'state' => (string) $run['state'],
                'trigger' => ($run['trigger'] ?? '') === 'handmatig' ? 'handmatig' : 'schema',
                'started_at' => self::time($run['started_at']),
                'finished_at' => self::time($run['finished_at'] ?? null),
                'files' => array_slice($files, 0, 4),
                'message' => self::text($run['message'] ?? null, 300),
            ];
        }

        return [
            'enabled' => ($raw['enabled'] ?? true) !== false,
            'day' => is_int($day) && $day >= 0 && $day <= 6 ? $day : 0,
            'time' => is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1 ? $time : '04:30',
            'runs' => array_slice($runs, 0, self::MAX_RUNS),
        ];
    }

    private static function text(mixed $value, int $length): string
    {
        return is_string($value) ? mb_substr(trim((string) preg_replace('/[\x00-\x1f\x7f]/u', '', $value)), 0, $length) : '';
    }

    private static function id(mixed $value): string
    {
        return is_string($value) ? mb_substr((string) preg_replace('/[^\w-]/', '', $value), 0, 120) : '';
    }

    private static function time(mixed $value): string
    {
        if (! is_string($value) || $value === '' || strlen($value) > 40) {
            return '';
        }
        try {
            return CarbonImmutable::parse($value)->utc()->toIso8601String();
        } catch (\Throwable) {
            return '';
        }
    }

    private function secret(string $name): string
    {
        $sealed = $this->current()->array(self::SECRETS)[$name] ?? null;
        if (! is_string($sealed) || $sealed === '') {
            return '';
        }
        try {
            return Crypt::decryptString($sealed);
        } catch (DecryptException) {
            return '';
        }
    }

    private function storeSecret(string $name, #[\SensitiveParameter] string $value): void
    {
        $secrets = $this->current()->array(self::SECRETS);
        $secrets[$name] = $value === '' ? '' : Crypt::encryptString($value);
        $this->settings->set(self::SECRETS, $secrets);
    }

    /**
     * The stored values as they are now. The client, the connector and the rounds each hold their own instance of
     * this class, and Settings keeps what it read; reading afresh means one never writes back an older state.
     */
    private function current(): Settings
    {
        return new Settings;
    }
}
