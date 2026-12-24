<?php

namespace App\Domains\Webshop\Http\Content;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\Content\ContentRefused;
use App\Domains\Webshop\Content\ContentSanitizer;
use App\Domains\Webshop\Content\ShopContent;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Several place pages at once in Beheer > Webshop-inhoud (ADR 0178): adding them from a list of names, and publishing them.
 */
final class PlacePagesController
{
    /** Pages with a fixed place in the shop; no place gets their address. */
    private const array RESERVED = ['over-ons', ContentSanitizer::TEMPLATE_SLUG];

    public function __construct(private readonly ShopContent $content, private readonly ShopContentView $view, private readonly AuditLog $audit) {}

    /**
     * POST /api/webshop/content/places: a draft per name. A name that already has a page, or that gives no address, is
     * skipped and reported.
     *
     * @throws ContentRefused
     */
    public function store(StorePlacePagesRequest $request): JsonResponse
    {
        $names = [];
        $pages = [];
        $skipped = [];
        foreach ($request->names() as $name) {
            $slug = rtrim(substr(ContentSanitizer::slugify($name), 0, 60), '-');
            if (isset($pages[$slug])) {
                continue;
            }
            if (in_array($slug, self::RESERVED, true)) {
                $skipped[] = ['name' => $name, 'reason' => 'exists'];

                continue;
            }
            try {
                $pages[$slug] = ContentSanitizer::page($slug, ['title' => $name, 'type' => ContentSanitizer::PLACE, 'blocks' => []]);
                $names[$slug] = $name;
            } catch (ContentRefused) {
                $skipped[] = ['name' => $name, 'reason' => 'invalid'];
            }
        }
        /** @var User $user */
        $user = $request->user();
        $added = $this->content->addPages($pages, $user->id);
        foreach (array_diff_key($names, array_flip($added)) as $name) {
            $skipped[] = ['name' => $name, 'reason' => 'exists'];
        }
        if ($added !== []) {
            $this->audit->record('webshop.content_saved', $user->id, ['part' => 'plaatspagina\'s', 'count' => count($added)]);
        }

        return new JsonResponse(['view' => $this->view->toArray(), 'added' => count($added), 'skipped' => $skipped]);
    }

    /** POST /api/webshop/content/places/publish: publishes the drafts of the chosen places, except what changed since the list was loaded. */
    public function publish(PublishPlacePagesRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $counts = $this->content->publishPlaces($request->seen(), $user->id);
        if ($counts['published'] > 0) {
            $this->audit->record('webshop.content_published', $user->id, ['part' => 'plaatspagina\'s', 'count' => $counts['published']]);
        }

        return new JsonResponse(['view' => $this->view->toArray(), ...$counts]);
    }
}
