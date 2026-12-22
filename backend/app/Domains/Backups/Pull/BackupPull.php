<?php

namespace App\Domains\Backups\Pull;

use App\Domains\Backups\CloudArchive;
use App\Domains\Backups\DriveArchiveCopy;
use App\Domains\Backups\DriveClient;
use App\Domains\Backups\DriveError;
use App\Domains\Backups\DriveSettings;
use App\Domains\Backups\ServerBackups;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * What the restore test on the home Proxmox may fetch (ADR 0165): the newest dump of the app, or the newest base
 * backup with the WAL files a replay from it needs. A file is served from the server's mirror when it is still there
 * (one day), else fetched from the Google Drive copy. Only names in the exact forms of the backups are accepted; the
 * files are encrypted with the master key, which never leaves the server and the Proxmox.
 *
 * @phpstan-type PullFile array{name: string, size: int, made_at: string}
 */
final class BackupPull
{
    public function __construct(
        private readonly ServerBackups $backups,
        private readonly CloudArchive $archive,
        private readonly DriveSettings $settings,
        private readonly DriveClient $client,
        private readonly DriveArchiveCopy $driveArchive,
    ) {}

    /**
     * The newest backup of a kind plus what production looks like now (for the comparison in the report). `base`
     * adds the WAL names from its first segment onwards. Null when there is no backup of that kind.
     *
     * @param  'dump'|'base'  $kind
     * @return array{kind: string, file: PullFile, wal: list<string>, production: array{tables: int, migrations: int, build: string}}|null
     *
     * @throws DriveError
     */
    public function latest(string $kind): ?array
    {
        $file = $kind === 'dump' ? $this->latestDump() : $this->latestBase();
        if ($file === null) {
            return null;
        }
        $wal = [];
        if ($kind === 'base') {
            $names = array_column($this->archive->list('wal'), 'name');
            if ($this->settings->connected()) {
                $names = [...$names, ...$this->driveArchive->names($this->client->ensureFolder(), 'wal')];
            }
            $wal = CloudArchive::walFrom($names, (string) CloudArchive::startSegment($file['name']));
        }

        return ['kind' => $kind, 'file' => $file, 'wal' => $wal, 'production' => $this->production()];
    }

    /** Whether a name is one the pull API may hand out: a dump of the app, a WAL file, a base backup, or their .hmac. */
    public static function allowed(string $name): bool
    {
        $file = str_ends_with($name, '.hmac') ? substr($name, 0, -5) : $name;

        return ServerBackups::schemaOf($file) === 'hub' || CloudArchive::kindOf($file) !== null;
    }

    /**
     * A readable path for an allowed name: the local file, or a temporary download from Drive (`temporary` true: the
     * caller removes it after sending). Null when the file exists nowhere.
     *
     * @return array{path: string, temporary: bool}|null
     *
     * @throws DriveError
     */
    public function open(string $name): ?array
    {
        if (! self::allowed($name)) {
            return null;
        }
        $local = CloudArchive::kindOf($name) !== null ? $this->archive->path($name) : $this->backups->path($name);
        if ($local !== null) {
            return ['path' => $local, 'temporary' => false];
        }
        if (! $this->settings->connected()) {
            return null;
        }
        $folderId = $this->client->ensureFolder();
        $id = CloudArchive::kindOf($name) !== null
            ? $this->driveArchive->locate($folderId, $name)
            : (array_column($this->client->list($folderId), 'id', 'name')[$name] ?? null);
        if ($id === null) {
            return null;
        }
        $directory = storage_path('app/private/backup-pull');
        File::ensureDirectoryExists($directory, 0700);
        // Leftovers of a send that broke off (the response removes its file after sending).
        foreach (File::files($directory) as $stale) {
            if ($stale->getMTime() < time() - 3600) {
                File::delete($stale->getPathname());
            }
        }
        $target = $directory.'/'.Str::uuid()->toString();
        $this->client->download($id, $target);

        return ['path' => $target, 'temporary' => true];
    }

    /**
     * @return PullFile|null
     *
     * @throws DriveError
     */
    private function latestDump(): ?array
    {
        $local = array_values(array_filter($this->backups->list(), static fn (array $backup): bool => $backup['schema'] === 'hub'))[0] ?? null;
        if ($local !== null) {
            return ['name' => $local['name'], 'size' => $local['size'], 'made_at' => $local['made_at']];
        }
        if (! $this->settings->connected()) {
            return null;
        }
        foreach ($this->client->list($this->client->ensureFolder()) as $file) {
            if (ServerBackups::schemaOf($file['name']) === 'hub') {
                return ['name' => $file['name'], 'size' => $file['size'], 'made_at' => ServerBackups::madeAt($file['name'])?->toIso8601String() ?? ''];
            }
        }

        return null;
    }

    /**
     * The newest base backup stays local (servertaak 0021); Drive only when the mirror has none.
     *
     * @return PullFile|null
     *
     * @throws DriveError
     */
    private function latestBase(): ?array
    {
        $bases = $this->archive->list('base');
        $local = end($bases);
        if ($local !== false) {
            return ['name' => $local['name'], 'size' => $local['size'], 'made_at' => $local['made_at']];
        }
        if (! $this->settings->connected()) {
            return null;
        }
        $names = $this->driveArchive->names($this->client->ensureFolder(), 'base');
        $name = end($names);

        return $name === false ? null : ['name' => $name, 'size' => 0, 'made_at' => CloudArchive::baseMadeAt($name)?->toIso8601String() ?? ''];
    }

    /**
     * Tables and applied migrations of the running app, the yardstick for the restored copy, and the commit its image
     * was built from (APP_VERSION is `0.0.0-<commit>`; empty when unknown), so the restore test migrates with the
     * version production runs (Melding: TAK-0329).
     *
     * @return array{tables: int, migrations: int, build: string}
     */
    private function production(): array
    {
        // Catalogue and framework counts of the whole schema (no tenant data), the same the restored copy is counted by.
        $tables = DB::scalar("SELECT count(*) FROM information_schema.tables WHERE table_schema = current_schema() AND table_type = 'BASE TABLE'");
        $migrations = DB::scalar('SELECT count(*) FROM migrations');

        $version = config('app.version');
        $build = is_string($version) && preg_match('/^0\.0\.0-([0-9a-f]{40})$/', $version, $match) === 1 ? $match[1] : '';

        return ['tables' => is_numeric($tables) ? (int) $tables : 0, 'migrations' => is_numeric($migrations) ? (int) $migrations : 0, 'build' => $build];
    }
}
