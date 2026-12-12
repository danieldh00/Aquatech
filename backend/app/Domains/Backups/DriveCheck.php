<?php

namespace App\Domains\Backups;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * The check of the Drive copy (ADR 0115), in place of the restore test of the old app: the app cannot run pg_restore
 * and has no key to open a dump, so it checks that the copy on Drive is whole. Per schema it fetches the newest dump on
 * Drive as a stream into a temporary directory (always removed), compares size and checksum with what Google reports
 * and with the dump on the server (SHA-256), and the `.hmac` with the one on the server. Runs on its schedule
 * (`backupDriveCheck`: day and time, the first time right away, a missed week is caught up) or by hand; the last 12
 * runs are kept.
 *
 * @phpstan-import-type CheckFile from DriveSettings
 * @phpstan-import-type CheckRun from DriveSettings
 */
final class DriveCheck
{
    public const string LOCK = 'backups:drive-check';

    /** A newest copy on Drive older than this is a warning. */
    private const int STALE_HOURS = 36;

    public function __construct(
        private readonly DriveSettings $settings,
        private readonly DriveClient $client,
        private readonly ServerBackups $backups,
    ) {}

    /** Whether the check is due now by its schedule (and Drive is connected). */
    public function due(?CarbonImmutable $now = null): bool
    {
        $check = $this->settings->check();
        if (! $check['enabled'] || ! $this->settings->connected()) {
            return false;
        }
        $last = $check['runs'][0]['started_at'] ?? '';

        return $last === '' || CarbonImmutable::parse($last)->lessThan(self::lastDueAt($check['day'], $check['time'], $now ?? CarbonImmutable::now()));
    }

    /** The scheduler: runs the check when it is due. */
    public function tick(): void
    {
        if ($this->due()) {
            $this->run('schema');
        }
    }

    /**
     * Runs the check once (one at a time) and keeps the outcome.
     *
     * @param  'schema'|'handmatig'  $trigger
     * @return CheckRun|null null when another check is running
     */
    public function run(string $trigger): ?array
    {
        $lock = Cache::lock(self::LOCK, 3600);
        if (! $lock->get()) {
            return null;
        }
        $started = CarbonImmutable::now()->toIso8601String();
        $this->store(['state' => 'bezig', 'trigger' => $trigger, 'started_at' => $started, 'finished_at' => '', 'files' => [], 'message' => 'De controle loopt.'], false);
        $directory = storage_path('app/private/backup-check-'.bin2hex(random_bytes(6)));
        try {
            File::ensureDirectoryExists($directory, 0700);
            $run = $this->compare($directory);
        } catch (DriveError $error) {
            $run = ['state' => 'mislukt', 'files' => [], 'message' => $error->getMessage()];
        } catch (Throwable $error) {
            report($error);
            $run = ['state' => 'mislukt', 'files' => [], 'message' => 'De controle liep vast door een interne fout.'];
        } finally {
            File::deleteDirectory($directory);
            $lock->release();
        }
        $result = ['trigger' => $trigger, 'started_at' => $started, 'finished_at' => CarbonImmutable::now()->toIso8601String(), ...$run];
        $this->store($result, true);

        return DriveSettings::cleanCheck(['runs' => [$result]])['runs'][0];
    }

    /**
     * @return array{state: string, files: list<CheckFile>, message: string}
     *
     * @throws DriveError
     */
    private function compare(string $directory): array
    {
        $remote = $this->client->list($this->client->ensureFolder());
        $byName = array_column($remote, null, 'name');
        $newest = [];
        foreach ($remote as $file) {
            $schema = ServerBackups::schemaOf($file['name']);
            if ($schema !== '' && ! str_ends_with($file['name'], '.hmac') && ! isset($newest[$schema])) {
                $newest[$schema] = $file;
            }
        }
        if ($newest === []) {
            return ['state' => 'mislukt', 'files' => [], 'message' => 'Er staan geen back-ups op Google Drive.'];
        }
        $files = [];
        $state = 'geslaagd';
        foreach ($newest as $file) {
            $outcome = $this->checkFile($file, $byName[$file['name'].'.hmac'] ?? null, $directory);
            $files[] = $outcome['file'];
            $state = self::worst($state, $outcome['state']);
        }
        $messages = ['geslaagd' => 'De kopie op Google Drive is compleet en gelijk aan de back-up op de server.', 'waarschuwing' => 'De kopie is te lezen, maar er zijn opmerkingen.', 'mislukt' => 'De kopie op Google Drive klopt niet.'];

        return ['state' => $state, 'files' => $files, 'message' => $messages[$state]];
    }

    /**
     * @param  array{id: string, name: string, size: int, sha256: string}  $file
     * @param  array{id: string, name: string, size: int, sha256: string}|null  $hmac
     * @return array{state: string, file: CheckFile}
     *
     * @throws DriveError
     */
    private function checkFile(array $file, ?array $hmac, string $directory): array
    {
        $target = $directory.'/'.$file['name'];
        $size = $this->client->download($file['id'], $target);
        $notes = [];
        $state = 'geslaagd';
        if ($file['size'] > 0 && $size !== $file['size']) {
            return ['state' => 'mislukt', 'file' => self::line($file, $size, false, false, 'Download onvolledig: '.$size.' van '.$file['size'].' bytes.')];
        }
        if ($file['sha256'] !== '' && hash_file('sha256', $target) !== strtolower($file['sha256'])) {
            return ['state' => 'mislukt', 'file' => self::line($file, $size, false, false, 'De controlesom klopt niet met wat Google opgeeft.')];
        }
        $local = $this->backups->sha256($file['name']);
        $match = null;
        if ($local === null) {
            $state = 'waarschuwing';
            $notes[] = 'Niet meer op de server, dus alleen tegen de controlesom van Google gecontroleerd.';
        } else {
            $match = hash_file('sha256', $target) === $local;
            if (! $match) {
                return ['state' => 'mislukt', 'file' => self::line($file, $size, true, false, 'Wijkt af van de back-up op de server.')];
            }
        }
        if ($hmac === null) {
            $state = 'waarschuwing';
            $notes[] = 'Het .hmac-bestand ontbreekt op Drive.';
        } else {
            $hmacPath = $this->backups->path($file['name'].'.hmac');
            if ($hmacPath !== null) {
                $this->client->download($hmac['id'], $target.'.hmac');
                if (hash_file('sha256', $target.'.hmac') !== hash_file('sha256', $hmacPath)) {
                    return ['state' => 'mislukt', 'file' => self::line($file, $size, true, $match, 'Het .hmac-bestand op Drive wijkt af van dat op de server.')];
                }
            }
        }
        $made = ServerBackups::madeAt($file['name']);
        if ($made !== null && $made->addHours(self::STALE_HOURS)->isPast()) {
            $state = 'waarschuwing';
            $notes[] = 'De nieuwste kopie op Drive is ouder dan '.self::STALE_HOURS.' uur.';
        }

        return ['state' => $state, 'file' => self::line($file, $size, $local !== null, $match, $notes === [] ? 'In orde.' : implode(' ', $notes))];
    }

    /**
     * @param  array{id: string, name: string, size: int, sha256: string}  $file
     * @return CheckFile
     */
    private static function line(array $file, int $size, bool $local, ?bool $match, string $message): array
    {
        return ['name' => $file['name'], 'size' => $size, 'drive_size' => $file['size'], 'local' => $local, 'match' => $match, 'message' => $message];
    }

    /**
     * Puts a run at the top of the history; a finished run replaces the running one it belongs to.
     *
     * @param  array{started_at: string}&array<string, mixed>  $run
     */
    private function store(array $run, bool $replace): void
    {
        $runs = $this->settings->check()['runs'];
        $first = $runs[0] ?? null;
        if ($replace && $first !== null && $first['state'] === 'bezig' && $first['started_at'] === CarbonImmutable::parse($run['started_at'])->utc()->toIso8601String()) {
            array_shift($runs);
        }
        $this->settings->saveCheck(['runs' => [$run, ...$runs]]);
    }

    private static function worst(string $left, string $right): string
    {
        $order = ['geslaagd' => 0, 'waarschuwing' => 1, 'mislukt' => 2];

        return $order[$right] > $order[$left] ? $right : $left;
    }

    /** The last scheduled moment (weekday 0 = Sunday, time in Europe/Amsterdam) that is not in the future. */
    public static function lastDueAt(int $day, string $time, CarbonImmutable $now): CarbonImmutable
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));
        $local = $now->setTimezone('Europe/Amsterdam');
        for ($offset = 0; $offset <= 7; $offset++) {
            $candidate = $local->subDays($offset)->setTime($hours, $minutes);
            if ($candidate->dayOfWeek === $day && $candidate->lessThanOrEqualTo($local)) {
                return $candidate->utc();
            }
        }

        return $now;
    }
}
