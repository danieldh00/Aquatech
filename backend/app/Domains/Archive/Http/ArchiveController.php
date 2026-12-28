<?php

namespace App\Domains\Archive\Http;

use App\Domains\Archive\ArchiveKind;
use App\Domains\Audit\AuditLog;
use App\Domains\Planner\PlanStore;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Throwable;

/**
 * Beheer > Systeem > Archief (right `systeem`, ADR 0134): counts per kind, a preview and bulk archiving by filter, the
 * archive list with restoring, and removing archived records for good (password, code of the authenticator app and the
 * word VERWIJDEREN needed). A record that something else still points to cannot be removed and is reported back.
 */
final class ArchiveController
{
    /** The most records one purge removes. */
    public const int PURGE_MAX = 200;

    public function __construct(private readonly AuditLog $audit) {}

    /** GET /api/admin/archive: the number of active and archived records per kind. */
    public function counts(): JsonResponse
    {
        $kinds = [];
        foreach (ArchiveKind::KINDS as $kind) {
            $kinds[] = [
                'kind' => $kind,
                'label' => ArchiveKind::LABELS[$kind],
                'active' => ArchiveKind::all($kind)->whereNull('archived_at')->count(),
                'archived' => ArchiveKind::all($kind)->whereNotNull('archived_at')->count(),
            ];
        }

        return new JsonResponse(['kinds' => $kinds], 200, ['Cache-Control' => 'no-store']);
    }

    /** POST /api/admin/archive/preview: how many records the filter would archive, and how many it leaves because they are not settled. */
    public function preview(ArchiveFilterRequest $request): JsonResponse
    {
        $counts = [];
        foreach ($request->kinds() as $kind) {
            $counts[] = ['kind' => $kind, 'label' => ArchiveKind::LABELS[$kind], 'count' => $request->narrow(ArchiveKind::archivable($kind), $kind)->count(), 'held_back' => self::heldBack($request, $kind)];
        }

        return new JsonResponse(['kinds' => $counts, 'total' => array_sum(array_column($counts, 'count'))], 200, ['Cache-Control' => 'no-store']);
    }

    /** POST /api/admin/archive/apply: archives the records the filter matches. */
    public function apply(ArchiveFilterRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var list<array{kind: string, label: string, count: int, held_back: int}> $done */
        $done = [];
        $amounts = [];
        foreach ($request->kinds() as $kind) {
            $changed = $request->narrow(ArchiveKind::archivable($kind), $kind)->update(['archived_at' => now()]);
            $done[] = ['kind' => $kind, 'label' => ArchiveKind::LABELS[$kind], 'count' => $changed, 'held_back' => self::heldBack($request, $kind)];
            $amounts[$kind] = $changed;
        }
        $this->audit->record('archief_gearchiveerd', $user->id, $amounts);

        return new JsonResponse(['kinds' => $done, 'total' => array_sum(array_column($done, 'count'))]);
    }

    /** GET /api/admin/archive/list: a page of the archived records of one kind, most recently archived first. */
    public function list(ArchiveListRequest $request): JsonResponse
    {
        $kind = $request->string('kind')->toString();
        $query = ArchiveFilterRequest::search(ArchiveKind::archived($kind), $kind, $request->string('q')->toString());
        $page = $query->orderByDesc('archived_at')->orderBy('id')->paginate(50);

        return new JsonResponse([
            'data' => $page->getCollection()->map(static function (Model $row) use ($kind): array {
                [$title, $subtitle] = ArchiveKind::describe($kind, $row);
                $archivedAt = $row->getAttribute('archived_at');
                $key = $row->getKey();

                return ['id' => is_string($key) ? $key : '', 'title' => $title, 'subtitle' => $subtitle, 'archived_at' => $archivedAt instanceof CarbonInterface ? $archivedAt->toIso8601String() : null];
            })->all(),
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'per_page' => 50,
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /** POST /api/admin/archive/restore: brings archived records back. */
    public function restore(ArchiveRestoreRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $kind = $request->string('kind')->toString();
        $changed = ArchiveKind::archived($kind)->whereIn('id', $this->ids($request))->update(['archived_at' => null]);
        if ($changed > 0) {
            $this->audit->record('archief_teruggezet', $user->id, ['soort' => $kind, 'aantal' => $changed]);
        }

        return new JsonResponse(['changed' => $changed]);
    }

    /** POST /api/admin/archive/purge: removes archived records for good. */
    public function purge(ArchivePurgeRequest $request, PlanStore $plans): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($request->string('confirm')->toString() !== 'VERWIJDEREN') {
            throw ValidationException::withMessages(['confirm' => 'Typ VERWIJDEREN om te bevestigen.']);
        }
        $this->confirmIdentity($user, $request->string('password')->toString(), $request->string('code')->toString());

        $kind = $request->string('kind')->toString();
        $ids = $this->ids($request);
        $removed = 0;
        $purgeable = ArchiveKind::purgeable($kind)->whereIn('id', $ids)->pluck('id');
        $blocked = ArchiveKind::archived($kind)->whereIn('id', $ids)->count() - $purgeable->count();
        foreach ($purgeable as $id) {
            try {
                // Lock the parent row first: a concurrent insert of a referencing row takes a key-share lock on it, so the reference check and the delete cannot interleave with it.
                $deleted = DB::transaction(static function () use ($kind, $id, $plans): int {
                    $locked = ArchiveKind::purgeable($kind)->where('id', $id)->lockForUpdate()->pluck('id');

                    if ($locked->isEmpty()) {
                        return 0;
                    }
                    if ($kind === ArchiveKind::PLANS && is_string($id)) {
                        // The timeline has no foreign key and holds the name and the drawing: emptied together with the plan.
                        return ($plans->purge($id)['plan'] ?? false) ? 1 : 0;
                    }

                    return ArchiveKind::purgeable($kind)->toBase()->where('id', $id)->delete();
                });
                $deleted > 0 ? $removed++ : $blocked++;
            } catch (QueryException $error) {
                if ($error->getCode() !== '23503') {
                    throw $error;
                }
                $blocked++;
            }
        }
        $this->audit->record('archief_verwijderd', $user->id, ['soort' => $kind, 'aantal' => $removed, 'geblokkeerd' => $blocked]);

        return new JsonResponse(['removed' => $removed, 'blocked' => $blocked]);
    }

    private static function heldBack(ArchiveFilterRequest $request, string $kind): int
    {
        $query = ArchiveKind::heldBack($kind);

        return $query === null ? 0 : $request->narrow($query, $kind)->count();
    }

    /**
     * @return list<string>
     */
    private function ids(Request $request): array
    {
        return array_values(array_unique(array_map(static fn (mixed $id): string => is_string($id) ? $id : '', $request->array('ids'))));
    }

    /**
     * Checks the password and the code of the authenticator app; without confirmed two-factor authentication nothing is removed.
     *
     * @throws ValidationException
     */
    private function confirmIdentity(User $user, string $password, string $code): void
    {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['password' => 'Het wachtwoord klopt niet.']);
        }
        if ($user->two_factor_confirmed_at === null || $user->two_factor_secret === null) {
            throw ValidationException::withMessages(['code' => 'Zet eerst tweestapsverificatie aan in Mijn profiel om definitief te verwijderen.']);
        }
        try {
            $secret = decrypt($user->two_factor_secret);
            $valid = $code !== '' && is_string($secret) && app(TwoFactorAuthenticationProvider::class)->verify($secret, $code);
        } catch (Throwable) {
            $valid = false;
        }
        if (! $valid) {
            throw ValidationException::withMessages(['code' => 'De code klopt niet.']);
        }
    }
}
