<?php

namespace App\Domains\Backups;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The copy of the server dumps to Google Drive (ADR 0115). Every round puts the dumps of the last `keep_days` days that
 * are not on Drive yet in the folder (each with its `.hmac`), then removes dumps on Drive older than `keep_days` (the
 * newest 3 per schema always stay). What goes to Google is already encrypted on the server: Google cannot read it.
 * One round at a time; automatic rounds wait 15 minutes after a failure and stop when Google asks to connect again;
 * "Nu uploaden" always runs. On a stack with its own database the same round copies the WAL files and base backups
 * (DriveArchiveCopy, ADR 0165).
 *
 * @phpstan-type SyncResult array{uploaded: list<string>, removed: list<string>, skipped?: string, error?: string, code?: string}
 */
final class DriveBackup
{
    public const string LOCK = 'backups:drive-round';

    private const int RETRY_AFTER_MINUTES = 15;

    /** The newest dumps per schema that always stay on Drive, also when they are older than the retention. */
    private const int KEEP_NEWEST = 3;

    public function __construct(
        private readonly DriveSettings $settings,
        private readonly DriveClient $client,
        private readonly ServerBackups $backups,
        private readonly DriveArchiveCopy $archive,
    ) {}

    /**
     * One round: upload and clean up.
     *
     * @param  'automatisch'|'handmatig'  $source
     * @return SyncResult
     */
    public function sync(string $source = 'automatisch'): array
    {
        $config = $this->settings->config();
        if (! $this->settings->connected()) {
            return ['uploaded' => [], 'removed' => [], 'skipped' => 'not_connected'];
        }
        if ($source === 'automatisch') {
            $state = $this->settings->state();
            if (! $config['enabled']) {
                return ['uploaded' => [], 'removed' => [], 'skipped' => 'disabled'];
            }
            $recentFailure = $state['last_fail_at'] !== '' && CarbonImmutable::parse($state['last_fail_at'])->addMinutes(self::RETRY_AFTER_MINUTES)->isFuture();
            if ($state['needs_reconnect'] || $recentFailure) {
                return ['uploaded' => [], 'removed' => [], 'skipped' => 'backoff'];
            }
        }
        $lock = Cache::lock(self::LOCK, 1800);
        if (! $lock->get()) {
            return ['uploaded' => [], 'removed' => [], 'skipped' => 'busy'];
        }
        try {
            return $this->round($config['keep_days'], $source);
        } finally {
            $lock->release();
        }
    }

    /**
     * Checks token, folder and listing without uploading.
     *
     * @return array{ok: bool, message: string}
     */
    public function test(): array
    {
        try {
            $this->client->list($this->client->ensureFolder());
        } catch (DriveError $error) {
            $this->settings->record(false, 'test', $error->getMessage(), 'handmatig');

            return ['ok' => false, 'message' => $error->getMessage()];
        }
        $this->settings->record(true, 'test', 'Verbinding met Google Drive werkt', 'handmatig');

        return ['ok' => true, 'message' => 'De verbinding met Google Drive werkt.'];
    }

    /**
     * @return SyncResult
     */
    private function round(int $keepDays, string $source): array
    {
        $since = CarbonImmutable::now()->subDays($keepDays);
        $uploaded = [];
        try {
            $folderId = $this->client->ensureFolder();
            $onDrive = array_column($this->client->list($folderId), 'name');
            // What Drive really holds decides, not what this app remembers: another folder or account, or a file removed
            // in Drive, gets its copy again (Melding: TAK-0386).
            $known = array_column($this->settings->state()['uploaded'], 'name');
            foreach ($this->backups->list() as $backup) {
                $complete = in_array($backup['name'], $onDrive, true) && in_array($backup['name'], $known, true);
                if ($complete || CarbonImmutable::parse($backup['made_at'])->lessThan($since)) {
                    continue;
                }
                $path = $this->backups->path($backup['name']);
                if ($path === null) {
                    continue;
                }
                $driveId = '';
                if (! in_array($backup['name'], $onDrive, true)) {
                    $driveId = $this->client->upload($path, $backup['name'], $folderId)['drive_id'];
                }
                $onDrive[] = $backup['name'];
                $hmac = $this->backups->path($backup['name'].'.hmac');
                if ($hmac !== null && ! in_array($backup['name'].'.hmac', $onDrive, true)) {
                    $this->client->upload($hmac, $backup['name'].'.hmac', $folderId);
                    $onDrive[] = $backup['name'].'.hmac';
                }
                $uploaded[] = $backup['name'];
                $state = $this->settings->state();
                $this->settings->saveState(['uploaded' => array_slice([
                    ['name' => $backup['name'], 'drive_id' => $driveId, 'size' => $backup['size'], 'at' => CarbonImmutable::now()->toIso8601String()],
                    ...array_values(array_filter($state['uploaded'], static fn (array $entry): bool => $entry['name'] !== $backup['name'])),
                ], 0, DriveSettings::MAX_UPLOADED)]);
                $this->settings->record(true, 'upload', $backup['name'].' geüpload ('.$backup['size'].' bytes)', $source);
            }
            $removed = $this->prune($folderId, $since);
            // WAL files and base backups of a stack with its own database (ADR 0165); nothing on apps01.
            // The host may drop a local dump only when Drive holds it with its .hmac (Melding: TAK-0335).
            $copied = array_values(array_filter($onDrive, static fn (string $name): bool => ! str_ends_with($name, '.hmac')
                && in_array($name.'.hmac', $onDrive, true) && ! in_array($name, $removed, true)));
            $archive = $this->archive->sync($folderId, $keepDays, $copied);
            if ($archive['uploaded'] !== []) {
                $count = count($archive['uploaded']);
                $this->settings->record(true, 'upload', $count.' WAL- en basisback-upbestand'.($count === 1 ? '' : 'en').' geüpload', $source);
            }
            if ($archive['removed'] !== []) {
                $count = count($archive['removed']);
                $this->settings->record(true, 'opruimen', $count.' oud'.($count === 1 ? ' WAL- of basisback-upbestand' : 'e WAL- en basisback-upbestanden').' op Drive verwijderd', $source);
            }
            if ($removed !== []) {
                $this->settings->saveState(['uploaded' => array_values(array_filter($this->settings->state()['uploaded'], static fn (array $entry): bool => ! in_array($entry['name'], $removed, true)))]);
                $count = count($removed);
                $this->settings->record(true, 'opruimen', $count.' oude back-up'.($count === 1 ? '' : 's')." op Drive verwijderd (bewaartermijn: {$keepDays} dagen)", $source);
            }
            if ($uploaded === [] && $removed === [] && $archive['uploaded'] === [] && $source === 'handmatig') {
                $this->settings->record(true, 'upload', 'Alles staat al op Google Drive', $source);
            }

            return ['uploaded' => $uploaded, 'removed' => $removed];
        } catch (DriveError $error) {
            $this->settings->record(false, 'upload', $error->getMessage(), $source);
            Log::warning('Google Drive: back-up uploaden mislukt', ['code' => $error->reason]);

            return ['uploaded' => $uploaded, 'removed' => [], 'error' => $error->getMessage(), 'code' => $error->reason];
        }
    }

    /**
     * Removes dumps on Drive older than the retention (with their .hmac); the newest per schema always stay.
     *
     * @return list<string> names of the removed dumps
     *
     * @throws DriveError
     */
    private function prune(string $folderId, CarbonImmutable $since): array
    {
        $files = $this->client->list($folderId);
        $byName = array_column($files, null, 'name');
        // Newest first per schema, whatever order Drive returned: the newest dumps are never removed.
        usort($files, static fn (array $left, array $right): int => (ServerBackups::madeAt($right['name'])?->getTimestamp() ?? 0) <=> (ServerBackups::madeAt($left['name'])?->getTimestamp() ?? 0));
        $seen = [];
        $removed = [];
        foreach ($files as $file) {
            $made = ServerBackups::madeAt($file['name']);
            if ($made === null) {
                continue;
            }
            $schema = ServerBackups::schemaOf($file['name']);
            $seen[$schema] = ($seen[$schema] ?? 0) + 1;
            if ($seen[$schema] <= self::KEEP_NEWEST || $made->greaterThanOrEqualTo($since)) {
                continue;
            }
            if ($this->client->delete($file['id'])) {
                $removed[] = $file['name'];
                $hmac = $byName[$file['name'].'.hmac'] ?? null;
                if ($hmac !== null) {
                    $this->client->delete($hmac['id']);
                }
            }
        }

        return $removed;
    }
}
