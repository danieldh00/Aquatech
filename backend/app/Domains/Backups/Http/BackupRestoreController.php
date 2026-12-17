<?php

namespace App\Domains\Backups\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Backups\BackupHost;
use App\Domains\Backups\DriveClient;
use App\Domains\Backups\DriveError;
use App\Domains\Backups\DriveFetch;
use App\Domains\Backups\DriveSettings;
use App\Domains\Backups\Jobs\FetchDriveBackupJob;
use App\Domains\Backups\ServerBackups;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Beheer > Systeem > Back-ups (ADR 0156): the schedule, "Nu back-up maken", "Nu testen", the list of backups to
 * restore from (server dumps, physical chains, uploads and Google Drive), fetching from Drive, uploading in pieces
 * and the full restore. Everything that touches the server goes as a request file to the host (BackupHost).
 */
final class BackupRestoreController
{
    /** One upload piece; stays under the 8 MB request limit of the web server and PHP. */
    public const int CHUNK_BYTES = 4 * 1024 * 1024;

    /** A restore needs room for the decrypted copy too: keep at least this much free next to the upload. */
    private const int SPARE_BYTES = 1024 * 1024 * 1024;

    public function __construct(private readonly BackupHost $host, private readonly AuditLog $audit) {}

    /** PUT /api/admin/backups/schedule */
    public function schedule(ScheduleRequest $request): JsonResponse
    {
        if (! $this->host->configured()) {
            return self::notConfigured();
        }
        $schedule = $request->schedule();
        $this->host->saveSchedule($schedule);
        $this->audit->record('backup_schema.ingesteld', self::user($request)->id, $schedule);

        return new JsonResponse(['schedule' => $this->host->schedule()]);
    }

    /** POST /api/admin/backups/run: a full or incremental backup now. */
    public function run(RunBackupRequest $request): JsonResponse
    {
        $kind = $request->string('kind')->toString();

        return $this->ask($request, 'back-up-nu', ['kind' => $kind], 'backup.handmatig_gestart', ['soort' => $kind]);
    }

    /** POST /api/admin/backups/restore-test/run: the full-system restore test now. */
    public function test(Request $request): JsonResponse
    {
        return $this->ask($request, 'hersteltest-nu', [], 'hersteltest.handmatig_gestart', []);
    }

    /** GET /api/admin/backups/restore/sources: everything that can be restored from, plus the state of the host. */
    public function sources(ServerBackups $backups, DriveSettings $drive, DriveClient $client, DriveFetch $fetch): JsonResponse
    {
        $driveFiles = [];
        $driveError = '';
        if ($drive->connected()) {
            try {
                $listed = $client->list($client->ensureFolder());
                $macs = [];
                foreach ($listed as $file) {
                    if (str_ends_with($file['name'], '.hmac')) {
                        $macs[substr($file['name'], 0, -5)] = true;
                    }
                }
                foreach ($listed as $file) {
                    if (! str_ends_with($file['name'], '.hmac')) {
                        $driveFiles[] = ['id' => $file['id'], 'name' => $file['name'], 'size' => $file['size'], 'made_at' => ServerBackups::madeAt($file['name'])?->toIso8601String() ?? '', 'hmac' => isset($macs[$file['name']])];
                    }
                }
            } catch (DriveError $error) {
                $driveError = $error->getMessage();
            }
        }

        return new JsonResponse([
            'configured' => $this->host->configured(),
            'server' => array_map(static fn (array $backup): array => ['name' => $backup['name'], 'size' => $backup['size'], 'made_at' => $backup['made_at']], array_slice($backups->list(), 0, 60)),
            'chains' => $this->host->backups()['chains'],
            'uploads' => $this->host->uploads(),
            'drive' => ['connected' => $drive->connected(), 'files' => array_slice($driveFiles, 0, 60), 'error' => $driveError, 'fetch' => $fetch->state()],
            'pending' => $this->host->pending(),
            'restore' => $this->host->restore(),
            'chunk_bytes' => self::CHUNK_BYTES,
            'max_bytes' => BackupHost::MAX_UPLOAD_BYTES,
        ]);
    }

    /** POST /api/admin/backups/restore/drive: fetch a Drive backup to the server (in the queue). */
    public function fetchDrive(FetchDriveRequest $request, DriveSettings $drive, DriveClient $client, DriveFetch $fetch): JsonResponse
    {
        if ($this->host->filesDirectory() === '') {
            return self::notConfigured();
        }
        if (! $drive->connected()) {
            throw new DriveError('not_connected', 'Er is geen verbinding met Google Drive.', 409);
        }
        if ($fetch->running()) {
            return new JsonResponse(['message' => 'Er wordt al een back-up van Google Drive opgehaald.', 'code' => 'busy'], 409);
        }
        $fileId = $request->string('file_id')->toString();
        $listed = $client->list($client->ensureFolder());
        $file = collect($listed)->first(static fn (array $entry): bool => $entry['id'] === $fileId && ! str_ends_with($entry['name'], '.hmac'));
        if ($file === null) {
            return new JsonResponse(['message' => 'Deze back-up staat niet (meer) op Google Drive.'], 404);
        }
        if ($file['size'] > BackupHost::MAX_UPLOAD_BYTES) {
            return new JsonResponse(['message' => 'Deze back-up is te groot om terug te zetten.'], 413);
        }
        if (! $this->roomFor($file['size'])) {
            return self::noRoom();
        }
        $hmac = collect($listed)->first(static fn (array $entry): bool => $entry['name'] === $file['name'].'.hmac');
        $name = Str::uuid()->toString().'.dump.enc';
        $fetch->begin($name, $file['name']);
        FetchDriveBackupJob::dispatch($file['id'], $hmac['id'] ?? null, $name, $file['name']);
        $this->audit->record('herstel.drive_ophalen', self::user($request)->id, ['back-up' => $file['name']]);

        return new JsonResponse(['queued' => true, 'name' => $name], 202);
    }

    /** POST /api/admin/backups/restore/uploads: start an upload of a backup file in pieces. */
    public function startUpload(StartUploadRequest $request): JsonResponse
    {
        $directory = $this->host->filesDirectory();
        if ($directory === '') {
            return self::notConfigured();
        }
        $size = $request->integer('size');
        if (! $this->roomFor($size)) {
            return self::noRoom();
        }
        $id = Str::uuid()->toString();
        file_put_contents($directory.'/'.$id.'.dump.enc.deel', '');
        $this->audit->record('herstel.upload_gestart', self::user($request)->id, ['grootte' => $size]);

        return new JsonResponse(['id' => $id, 'chunk_bytes' => self::CHUNK_BYTES], 201);
    }

    /** PUT /api/admin/backups/restore/uploads/{id}?offset=N: one piece; the offset must be the size so far. */
    public function appendUpload(Request $request, string $id): JsonResponse
    {
        $path = $this->partial($id);
        if ($path === null) {
            return new JsonResponse(['message' => 'Deze upload bestaat niet (meer).'], 404);
        }
        $body = $request->getContent();
        if ($body === '' || strlen($body) > self::CHUNK_BYTES) {
            return new JsonResponse(['message' => 'Een stuk is leeg of te groot.'], 422);
        }
        // Check the offset and append under one exclusive lock: a retried piece can never be written twice.
        // r+b never creates: a piece that arrives after the upload was removed cannot bring the file back.
        $handle = @fopen($path, 'r+b');
        if ($handle === false) {
            return new JsonResponse(['message' => 'Deze upload bestaat niet (meer).'], 404);
        }
        try {
            flock($handle, LOCK_EX);
            clearstatcache(true, $path);
            $stat = fstat($handle);
            $size = $stat === false ? 0 : (int) $stat['size'];
            if ($request->integer('offset', -1) !== $size) {
                return new JsonResponse(['message' => 'Dit stuk sluit niet aan.', 'code' => 'offset', 'size' => $size], 409);
            }
            if ($size === 0 && ! str_starts_with($body, BackupHost::MAGIC)) {
                File::delete($path);

                return new JsonResponse(['message' => 'Dit is geen versleutelde back-up van AquaTech (.dump.enc).', 'errors' => ['file' => ['Dit is geen versleutelde back-up van AquaTech (.dump.enc).']]], 422);
            }
            if ($size + strlen($body) > BackupHost::MAX_UPLOAD_BYTES) {
                File::delete($path);

                return new JsonResponse(['message' => 'Een back-up mag hoogstens 4 GB zijn.'], 413);
            }
            fseek($handle, 0, SEEK_END);
            fwrite($handle, $body);
            fflush($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        return new JsonResponse(['size' => $size + strlen($body)]);
    }

    /** POST /api/admin/backups/restore/uploads/{id}/finish: the file is complete; with its .hmac when given. */
    public function finishUpload(FinishUploadRequest $request, string $id): JsonResponse
    {
        $path = $this->partial($id);
        if ($path === null) {
            return new JsonResponse(['message' => 'Deze upload bestaat niet (meer).'], 404);
        }
        if ((int) filesize($path) !== $request->integer('size')) {
            return new JsonResponse(['message' => 'De upload is niet compleet.', 'code' => 'incomplete', 'size' => (int) filesize($path)], 409);
        }
        $final = substr($path, 0, -strlen('.deel'));
        $label = BackupHost::text(basename($request->string('filename')->toString()), 120);
        $hmac = strtolower(trim($request->string('hmac')->toString()));
        if ($hmac !== '') {
            file_put_contents($final.'.hmac', $hmac."\n");
        }
        file_put_contents($final.'.naam', $label);
        rename($path, $final);
        $this->audit->record('herstel.upload_klaar', self::user($request)->id, ['bestand' => $label, 'controle' => $hmac !== '']);

        return new JsonResponse(['upload' => $this->host->upload(basename($final))], 201);
    }

    /** DELETE /api/admin/backups/restore/uploads/{name}: remove an uploaded or fetched backup (or a broken upload). */
    public function removeUpload(Request $request, string $name): JsonResponse
    {
        $partial = $this->partial($name);
        if ($partial !== null) {
            File::delete($partial);
        } elseif (! $this->host->removeUpload($name)) {
            return new JsonResponse(['message' => 'Dit bestand bestaat niet (meer).'], 404);
        }
        $this->audit->record('herstel.upload_verwijderd', self::user($request)->id, ['bestand' => $name]);

        return new JsonResponse(null, 204);
    }

    /** POST /api/admin/backups/restore: replace the whole live database by the chosen backup (done by the host). */
    public function restore(RestoreRequest $request): JsonResponse
    {
        $fields = ['source' => $request->string('source')->toString(), 'name' => $request->string('name')->toString(), 'label' => $request->label()];

        return $this->ask($request, 'terugzetten', $fields, 'herstel.volledig_gestart', ['bron' => $fields['source'], 'back-up' => $fields['name']]);
    }

    /**
     * Puts a request ready for the host and audits it.
     *
     * @param  array<string, string>  $fields
     * @param  array<string, bool|float|int|string|null>  $detail
     */
    private function ask(Request $request, string $action, array $fields, string $event, array $detail): JsonResponse
    {
        $user = self::user($request);
        $outcome = $this->host->ask($action, $fields, $user->name);
        if (isset($outcome['error'])) {
            return match ($outcome['error']) {
                'not_configured' => self::notConfigured(),
                'restoring' => new JsonResponse(['message' => 'Er wordt nu een back-up teruggezet. Wacht tot dat klaar is.', 'code' => 'restoring'], 409),
                default => new JsonResponse(['message' => 'De server is nog bezig met een vorige aanvraag. Probeer het zo opnieuw.', 'code' => 'busy'], 409),
            };
        }
        $this->audit->record($event, $user->id, $detail);

        return new JsonResponse(['queued' => true, 'id' => $outcome['id']], 202);
    }

    /** The path of an upload in progress by its id (uuid), or null. */
    private function partial(string $id): ?string
    {
        $id = str_ends_with($id, '.dump.enc') ? substr($id, 0, -strlen('.dump.enc')) : $id;
        $directory = $this->host->filesDirectory();
        if ($directory === '' || preg_match(BackupHost::FILE_NAME, $id.'.dump.enc') !== 1) {
            return null;
        }
        $path = $directory.'/'.$id.'.dump.enc.deel';

        return is_file($path) && ! is_link($path) ? $path : null;
    }

    /** Whether the disk has room for a file of this size plus a spare for the decrypted copy. */
    private function roomFor(int $size): bool
    {
        $free = @disk_free_space($this->host->filesDirectory());

        return $free === false || $free >= $size * 2 + self::SPARE_BYTES;
    }

    private static function notConfigured(): JsonResponse
    {
        return new JsonResponse(['message' => 'De koppeling met de server voor back-ups is niet ingericht (servertaak 0009).', 'code' => 'not_configured'], 409);
    }

    private static function noRoom(): JsonResponse
    {
        return new JsonResponse(['message' => 'Er is te weinig vrije schijfruimte op de server voor deze back-up.', 'code' => 'no_room'], 507);
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
