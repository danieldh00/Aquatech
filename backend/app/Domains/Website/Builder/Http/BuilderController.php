<?php

namespace App\Domains\Website\Builder\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Website\Admin\Kinds\Pages;
use App\Domains\Website\Builder\Blocks;
use App\Domains\Website\Builder\Layouts;
use App\Domains\Website\Builder\SiteStyles;
use App\Domains\Website\Builder\StartBlocks;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Models\PageLayout;
use App\Domains\Website\Pages\DatabasePages;
use App\Domains\Website\Pages\SiteLists;
use App\Domains\Website\WebsiteAddress;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A page of the website in the page builder (ADR 0196): what is on it, its draft, and publishing. */
final readonly class BuilderController
{
    public function __construct(private DatabasePages $site, private AuditLog $audit) {}

    /** GET /api/website/builder/{page}: everything the screen needs. */
    public function show(string $page): JsonResponse
    {
        $found = self::page($page);

        return new JsonResponse([
            'id' => $found->id,
            'title' => $found->title ?? $found->shownName(),
            'address' => $this->site->address($found),
            'site' => WebsiteAddress::site(),
            'is_draft' => $found->is_draft,
            'state' => self::state($found, Layouts::of($found->id), true),
            'pages' => $this->pages($found),
            'lists' => [
                'services' => SiteLists::services(),
                'projects' => SiteLists::projects(),
                'reviews' => SiteLists::reviews(),
                'steps' => SiteLists::steps(),
                'locations' => SiteLists::locations(),
            ],
            'footer' => $this->site->of($found)->footer,
            'styles' => SiteStyles::urls(),
        ]);
    }

    /** GET /api/website/builder/{page}/state: what is stored now, for who wants the version of somebody else. */
    public function current(string $page): JsonResponse
    {
        $found = self::page($page);

        return new JsonResponse(self::state($found, Layouts::of($found->id), true));
    }

    /** PUT /api/website/builder/{page}: the draft. It saves every few seconds, so the audit log only gets its start. */
    public function save(SaveLayoutRequest $request, string $page): JsonResponse
    {
        $found = self::page($page);
        $before = Layouts::of($found->id);
        $layout = Layouts::saveDraft($found, $request->blocks(), LayoutActionRequest::seenOf($request), self::actor($request));
        if ($layout->draft !== null && ($before?->draft === null || $before->updated_by !== $layout->updated_by)) {
            $this->record($request, 'website.page_draft', $found);
        }

        return new JsonResponse(self::state($found, $layout));
    }

    /** POST /api/website/builder/{page}/{action} */
    public function act(LayoutActionRequest $request, string $page, string $action): JsonResponse
    {
        $found = self::page($page);
        $seen = LayoutActionRequest::seenOf($request);
        $actor = self::actor($request);
        $layout = match ($action) {
            'publish' => Layouts::publish($found, $seen, $actor),
            'discard' => Layouts::discard($found, $seen),
            'revert' => Layouts::revert($found, $seen, $actor),
            'off' => Layouts::off($found, $seen, $actor),
            default => abort(404),
        };
        $this->record($request, match ($action) {
            'publish' => 'website.page_published',
            'discard' => 'website.page_draft_discarded',
            'revert' => 'website.page_reverted',
            'off' => 'website.page_builder_off',
        }, $found);

        return new JsonResponse(self::state($found, $layout, $action === 'discard' || $action === 'revert'));
    }

    /** @return array<string, mixed> */
    private static function state(Page $page, ?PageLayout $layout, bool $withBlocks = false): array
    {
        return [
            'version' => $layout?->version,
            'live' => $layout->live ?? false,
            'has_draft' => $layout?->draft !== null,
            'can_revert' => $layout?->previous !== null,
            'published_at' => $layout?->published_at?->toIso8601String(),
            ...($withBlocks ? ['blocks' => $layout === null ? StartBlocks::of($page) : Blocks::clean($layout->draft ?? $layout->published ?? [])] : []),
        ];
    }

    private static function page(string $id): Page
    {
        $page = Page::withDrafts()->findOrFail($id);
        abort_unless(Pages::canBuild($page), 404);

        return $page;
    }

    /** @return list<array{id: string, name: string, address: string|null}> Every page that can be built, to go there or to link to: nothing can link to a draft. */
    private function pages(Page $current): array
    {
        return array_values(Page::withDrafts()->where(static fn (Builder $query): Builder => $query->where('is_draft', false)->orWhere('id', $current->id))
            ->orderBy('id')->get(['id', 'name', 'title'])->filter(Pages::canBuild(...))
            ->map(fn (Page $page): array => [
                'id' => $page->id,
                'name' => $page->name === Page::HOME ? 'Home' : ($page->title ?? $page->shownName()),
                'address' => $this->site->address($page),
            ])->all());
    }

    private static function actor(Request $request): string
    {
        /** @var User $user */
        $user = $request->user();

        return $user->id;
    }

    private function record(Request $request, string $event, Page $page): void
    {
        $this->audit->record($event, self::actor($request), ['name' => $page->shownName()]);
    }
}
