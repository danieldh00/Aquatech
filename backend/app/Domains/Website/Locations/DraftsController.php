<?php

namespace App\Domains\Website\Locations;

use App\Domains\Audit\AuditLog;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Pages\LocationAddress;
use App\Domains\Website\WebsiteAddress;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/** The pages that visitors do not see yet: look at them, put them online or delete them, one or many at once. */
final readonly class DraftsController
{
    public function __construct(private AuditLog $audit) {}

    /** GET /api/website/drafts */
    public function index(DraftListRequest $request): JsonResponse
    {
        $pages = Page::withDrafts()->where('is_draft', true)->orderByDesc('id')->paginate(LocationCopies::MAX_PLACES, ['id', 'name', 'title', 'created_at'], 'page', max(1, $request->integer('page', 1)));
        $site = WebsiteAddress::site();
        $host = WebsiteAddress::hosts()[0] ?? '';

        return new JsonResponse([
            'total' => $pages->total(),
            'per_page' => $pages->perPage(),
            'rows' => array_map(static fn (Page $page): array => [
                'id' => $page->id,
                'name' => $page->title ?? $page->shownName(),
                'address' => LocationAddress::of($page->name),
                'created_at' => $page->created_at?->toIso8601String(),
                // On the website itself, where nobody is signed in: who has this address sees the draft for an hour.
                'preview' => $site === null ? null : $site.URL::temporarySignedRoute("website.{$host}.draft", now()->addHour(), ['page' => $page->id], absolute: false),
            ], array_values($pages->items())),
        ]);
    }

    /** POST /api/website/drafts/publish */
    public function publish(DraftsRequest $request): JsonResponse
    {
        ['online' => $online, 'refused' => $refused] = LocationCopies::publish($request->ids());
        $this->record($request, 'website.drafts_published', $online);

        return new JsonResponse(['done' => $online, 'refused' => $refused]);
    }

    /** POST /api/website/drafts/discard: to the archive. */
    public function discard(DraftsRequest $request): JsonResponse
    {
        $count = LocationCopies::discard($request->ids());
        $this->record($request, 'website.drafts_deleted', $count);

        return new JsonResponse(['done' => $count, 'refused' => []]);
    }

    private function record(Request $request, string $event, int $count): void
    {
        /** @var User $user */
        $user = $request->user();
        if ($count > 0) {
            $this->audit->record($event, $user->id, ['count' => $count]);
        }
    }
}
