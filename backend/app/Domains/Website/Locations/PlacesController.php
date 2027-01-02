<?php

namespace App\Domains\Website\Locations;

use App\Domains\Audit\AuditLog;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Pages\LocationAddress;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/** Many location pages from one example: choose it and type the places, check the list, and then make the drafts. */
final readonly class PlacesController
{
    public function __construct(private AuditLog $audit) {}

    /** GET /api/website/places: the pages that can be an example. */
    public function index(): JsonResponse
    {
        return new JsonResponse([
            'max' => LocationCopies::MAX_PLACES,
            'examples' => array_values(LocationCopies::examples()->get(['id', 'name', 'title', 'title2', 'meta_title', 'is_draft'])->map(static fn (Page $page): array => [
                'value' => $page->id,
                'label' => ($page->title ?? $page->shownName()).' ('.LocationAddress::of($page->name).')'.($page->is_draft ? ', concept' : ''),
                'place' => LocationCopies::guess($page),
            ])->all()),
        ]);
    }

    /** POST /api/website/places/check: only a look, store() checks everything again. */
    public function check(PlacesRequest $request): JsonResponse
    {
        return new JsonResponse(['rows' => LocationCopies::check($request->example(), $request->oldPlace(), $request->places())]);
    }

    /** POST /api/website/places/preview: every text of one copy in which the place name was. */
    public function preview(PlacePreviewRequest $request): JsonResponse
    {
        return new JsonResponse(['texts' => LocationCopies::preview($request->example(), $request->oldPlace(), $request->string('new')->toString())]);
    }

    /** POST /api/website/places */
    public function store(PlacesRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $made = LocationCopies::make($request->example(), $request->oldPlace(), $request->places(), $user->id);
        if ($made !== []) {
            $this->audit->record('website.drafts_made', $user->id, ['count' => count($made), 'name' => $request->example()->shownName()]);
        }

        return new JsonResponse(['made' => $made], 201);
    }
}
