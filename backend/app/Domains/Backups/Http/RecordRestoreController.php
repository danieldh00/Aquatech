<?php

namespace App\Domains\Backups\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Backups\BackupHost;
use App\Domains\Backups\RecordRestore;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Restoring single records from a backup (ADR 0156): open a backup as a read-only source (the host does that), search
 * it per kind, compare one record with the live one and put it back. The source closes by itself after four hours.
 */
final class RecordRestoreController
{
    public function __construct(private readonly BackupHost $host, private readonly RecordRestore $records, private readonly AuditLog $audit) {}

    /** GET /api/admin/backups/records: the state of the source and the kinds that can come back. */
    public function show(): JsonResponse
    {
        return new JsonResponse([
            'source' => $this->host->source(),
            'available' => $this->records->available(),
            'pending' => $this->host->pending(),
            'kinds' => array_map(static fn (string $key, array $entity): array => ['key' => $key, 'label' => $entity['label']], array_keys(RecordRestore::ENTITIES), RecordRestore::ENTITIES),
        ]);
    }

    /** POST /api/admin/backups/records/open: ask the host to open a backup as source. */
    public function open(OpenSourceRequest $request): JsonResponse
    {
        $fields = ['source' => $request->string('source')->toString(), 'name' => $request->string('name')->toString(), 'label' => $request->label()];
        $user = self::user($request);
        $outcome = $this->host->ask('bron-openen', $fields, $user->name);
        if (isset($outcome['error'])) {
            return self::refused($outcome['error']);
        }
        $this->audit->record('herstel.bron_geopend', $user->id, ['bron' => $fields['source'], 'back-up' => $fields['name']]);

        return new JsonResponse(['queued' => true, 'id' => $outcome['id']], 202);
    }

    /** POST /api/admin/backups/records/close: close the source before it expires. */
    public function close(Request $request): JsonResponse
    {
        $user = self::user($request);
        $outcome = $this->host->ask('bron-sluiten', [], $user->name);
        if (isset($outcome['error'])) {
            return self::refused($outcome['error']);
        }
        $this->audit->record('herstel.bron_gesloten', $user->id);

        return new JsonResponse(['queued' => true, 'id' => $outcome['id']], 202);
    }

    /** GET /api/admin/backups/records/{kind}?q=: records of one kind in the backup. */
    public function search(SearchRecordsRequest $request, string $kind): JsonResponse
    {
        if (! isset(RecordRestore::ENTITIES[$kind])) {
            return new JsonResponse(['message' => 'Deze soort kan niet worden teruggezet.'], 404);
        }
        if (! $this->records->available()) {
            return self::closed();
        }

        return new JsonResponse(['records' => $this->records->search($kind, $request->string('q')->toString())]);
    }

    /** GET /api/admin/backups/records/{kind}/{id}: the difference between the backup and the live record. */
    public function compare(string $kind, string $id): JsonResponse
    {
        if (! isset(RecordRestore::ENTITIES[$kind]) || ! self::uuid($id)) {
            return new JsonResponse(['message' => 'Niet gevonden.'], 404);
        }
        if (! $this->records->available()) {
            return self::closed();
        }
        $record = $this->records->show($kind, $id);

        return $record === null
            ? new JsonResponse(['message' => 'Dit record staat niet in de back-up.'], 404)
            : new JsonResponse(['record' => $record]);
    }

    /** POST /api/admin/backups/records/{kind}/{id}: put the record (with its lines) back from the backup. */
    public function restore(RestoreRecordRequest $request, string $kind, string $id): JsonResponse
    {
        if (! isset(RecordRestore::ENTITIES[$kind]) || ! self::uuid($id)) {
            return new JsonResponse(['message' => 'Niet gevonden.'], 404);
        }
        if (! $this->records->available()) {
            return self::closed();
        }
        $outcome = $this->records->restore($kind, $id);
        if (isset($outcome['error'])) {
            $status = match ($outcome['error']) {
                'not_found' => 404,
                default => 409,
            };

            return new JsonResponse(['message' => $outcome['message'], 'code' => $outcome['error']], $status);
        }
        $this->audit->record('herstel.record_teruggezet', self::user($request)->id, [
            'soort' => $kind, 'id' => $id, 'nieuw' => $outcome['created'], 'back-up' => $this->host->source()['backup'],
        ]);

        return new JsonResponse(['restored' => true, 'created' => $outcome['created']]);
    }

    private static function uuid(string $id): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) === 1;
    }

    private static function closed(): JsonResponse
    {
        return new JsonResponse(['message' => 'Er is geen back-up geopend om uit terug te zetten.', 'code' => 'source_closed'], 409);
    }

    private static function refused(string $error): JsonResponse
    {
        return match ($error) {
            'not_configured' => new JsonResponse(['message' => 'De koppeling met de server voor back-ups is niet ingericht (servertaak 0009).', 'code' => 'not_configured'], 409),
            'restoring' => new JsonResponse(['message' => 'Er wordt nu een back-up teruggezet. Wacht tot dat klaar is.', 'code' => 'restoring'], 409),
            default => new JsonResponse(['message' => 'De server is nog bezig met een vorige aanvraag. Probeer het zo opnieuw.', 'code' => 'busy'], 409),
        };
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
