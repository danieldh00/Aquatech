<?php

namespace App\Domains\Backups;

use Carbon\CarbonImmutable;

/**
 * The cloud half of the WAL archive (ADR 0165): uploads the WAL files and base backups that servertaak 0021 put in the
 * mirror to the subfolders `wal` and `base` of the Drive folder (each with its `.hmac`; encrypted on the server, so
 * Google cannot read them), removes base backups older than `keep_days` (the newest KEEP_NEWEST_BASES always stay) and
 * every WAL file older than the oldest base backup kept, and tells the host what is on Drive, so it can drop local
 * copies. Runs inside the Drive round (DriveBackup) under its lock; a host without the archive has nothing to do.
 */
final class DriveArchiveCopy
{
    /** The newest base backups that always stay on Drive, also when they are older than the retention. */
    public const int KEEP_NEWEST_BASES = 2;

    public function __construct(
        private readonly DriveClient $client,
        private readonly CloudArchive $archive,
        private readonly BackupHost $host,
    ) {}

    /**
     * Uploads, prunes and reports. Returns the uploaded and removed names.
     *
     * @param  list<string>  $dumps  nightly dumps that are on Drive with their .hmac, for the report to the host
     * @return array{uploaded: list<string>, removed: list<string>}
     *
     * @throws DriveError
     */
    public function sync(string $folderId, int $keepDays, array $dumps = []): array
    {
        $local = ['wal' => $this->archive->list('wal'), 'base' => $this->archive->list('base')];
        if ($local['wal'] === [] && $local['base'] === []) {
            return ['uploaded' => [], 'removed' => []];
        }
        $uploaded = [];
        $onDrive = [];
        $folders = [];
        foreach (CloudArchive::KINDS as $kind) {
            $folders[$kind] = $this->client->ensureSubfolder($folderId, $kind);
            $listed = $this->client->list($folders[$kind], $kind);
            $onDrive[$kind] = array_column($listed, 'id', 'name');
            foreach ($local[$kind] as $file) {
                foreach ([$file['name'], $file['name'].'.hmac'] as $name) {
                    $path = $this->archive->path($name);
                    if ($path === null || isset($onDrive[$kind][$name])) {
                        continue;
                    }
                    $onDrive[$kind][$name] = $this->client->upload($path, $name, $folders[$kind])['drive_id'];
                    if (! str_ends_with($name, '.hmac')) {
                        $uploaded[] = $name;
                    }
                }
            }
        }
        $removed = $this->prune($onDrive, CarbonImmutable::now()->subDays($keepDays));
        $present = $dumps;
        foreach ($onDrive as $files) {
            foreach (array_keys($files) as $name) {
                if (! str_ends_with((string) $name, '.hmac') && ! in_array($name, $removed, true) && isset($files[$name.'.hmac'])) {
                    $present[] = (string) $name;
                }
            }
        }
        // Only files with their .hmac on Drive count as copied: without it a restore could not check them.
        $this->host->reportDriveCopy($present);

        return ['uploaded' => $uploaded, 'removed' => $removed];
    }

    /**
     * Removes old base backups and the WAL files nothing kept needs any more (each with its .hmac).
     *
     * @param  array<string, array<string, string>>  $onDrive  kind => name => Drive id
     * @return list<string>
     */
    private function prune(array $onDrive, CarbonImmutable $since): array
    {
        $bases = array_values(array_filter(array_keys($onDrive['base'] ?? []), static fn (string $name): bool => CloudArchive::startSegment($name) !== null));
        rsort($bases, SORT_STRING);
        $kept = [];
        $removed = [];
        foreach ($bases as $index => $name) {
            if ($index < self::KEEP_NEWEST_BASES || (CloudArchive::baseMadeAt($name)?->greaterThanOrEqualTo($since) ?? true)) {
                $kept[] = $name;

                continue;
            }
            if ($this->remove($onDrive['base'], $name)) {
                $removed[] = $name;
            }
        }
        if ($kept === []) {
            return $removed;
        }
        // The oldest base backup kept decides which WAL files are still needed; history files always stay.
        $oldestStart = (string) CloudArchive::startSegment((string) end($kept));
        foreach (array_keys($onDrive['wal'] ?? []) as $name) {
            $segment = CloudArchive::walSegment((string) $name);
            if (str_ends_with((string) $name, '.hmac') || $segment === '' || strcmp($segment, $oldestStart) >= 0) {
                continue;
            }
            if ($this->remove($onDrive['wal'], (string) $name)) {
                $removed[] = (string) $name;
            }
        }

        return $removed;
    }

    /**
     * @param  array<string, string>  $files
     */
    private function remove(array $files, string $name): bool
    {
        if (! $this->client->delete($files[$name])) {
            return false;
        }
        if (isset($files[$name.'.hmac'])) {
            $this->client->delete($files[$name.'.hmac']);
        }

        return true;
    }

    /**
     * The Drive id of a WAL file, base backup or its .hmac, for the pull API when the host has no local copy any more.
     *
     * @throws DriveError
     */
    public function locate(string $folderId, string $name): ?string
    {
        $kind = CloudArchive::kindOf($name);
        if ($kind !== 'wal' && $kind !== 'base') {
            return null;
        }
        $files = array_column($this->client->list($this->client->ensureSubfolder($folderId, $kind), $kind), 'id', 'name');

        return $files[$name] ?? null;
    }

    /**
     * The names of one kind on Drive (without .hmac), oldest first.
     *
     * @param  'wal'|'base'  $kind
     * @return list<string>
     *
     * @throws DriveError
     */
    public function names(string $folderId, string $kind): array
    {
        $names = array_values(array_filter(array_column($this->client->list($this->client->ensureSubfolder($folderId, $kind), $kind), 'name'), static fn (string $name): bool => ! str_ends_with($name, '.hmac')));
        sort($names, SORT_STRING);

        return $names;
    }
}
