<?php

namespace App\Domains\Website\Archive;

use App\Domains\Archive\ConfirmIdentity;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** What was deleted from the website: looking it up, putting it back and deleting it for good. */
final readonly class WebsiteArchiveController
{
    public function __construct(private WebsiteArchive $archive, private AuditLog $audit) {}

    /** GET /api/website/archive */
    public function index(ArchiveListRequest $request): JsonResponse
    {
        $labels = WebsiteArchive::labels();
        $found = $this->archive->page(trim($request->string('q')->toString()), $request->string('kind')->toString(), max(1, $request->integer('page', 1)));

        return new JsonResponse([
            'kinds' => array_map(static fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($labels), array_values($labels)),
            'per_page' => WebsiteArchive::PER_PAGE,
            'total' => $found['total'],
            'rows' => array_map(fn (array $row): array => [
                'id' => $row['key'],
                'kind' => $labels[$row['kind']],
                'name' => $this->archive->name($row['item']),
                'details' => $this->archive->details($row['item']),
                'image' => $this->archive->image($row['item']),
                'deleted_at' => $row['item']->deleted_at?->toIso8601String(),
            ], $found['items']),
        ]);
    }

    /** POST /api/website/archive/restore: what cannot come back stays in the archive, with the reason. */
    public function restore(ArchiveItemsRequest $request): JsonResponse
    {
        $restored = $refused = [];
        DB::transaction(function () use ($request, &$restored, &$refused): void {
            foreach ($this->archive->find($request->items(), lock: true) as $item) {
                $name = $this->archive->name($item);
                $obstacle = $this->archive->restore($item);
                $obstacle === null ? $restored[] = $name : $refused[] = "{$name}: {$obstacle}";
            }
        });
        $this->record($request, 'website.archive_restored', $restored);

        return new JsonResponse(['done' => count($restored), 'refused' => $refused]);
    }

    /** POST /api/website/archive/delete */
    public function destroy(DeleteForGoodRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        ConfirmIdentity::check($user, $request->string('password')->toString(), $request->string('code')->toString());
        $deleted = [];
        DB::transaction(function () use ($request, &$deleted): void {
            $items = $this->archive->find($request->items(), lock: true);
            $deleted = array_values(array_map($this->archive->name(...), $items));
            array_walk($items, fn ($item) => $this->archive->destroy($item));
        });
        $this->record($request, 'website.archive_deleted', $deleted);

        return new JsonResponse(['done' => count($deleted), 'refused' => []]);
    }

    /** @param  list<string>  $names */
    private function record(ArchiveItemsRequest $request, string $event, array $names): void
    {
        /** @var User $user */
        $user = $request->user();
        if ($names !== []) {
            $this->audit->record($event, $user->id, ['count' => count($names), 'names' => implode(', ', array_slice($names, 0, 20))]);
        }
    }
}
