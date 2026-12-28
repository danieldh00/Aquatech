<?php

namespace App\Domains\Webshop\Http\Content;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\Content\ContentRefused;
use App\Domains\Webshop\Content\ContentSanitizer;
use App\Domains\Webshop\Content\HomeBlocks;
use App\Domains\Webshop\Content\ShopContent;
use App\Domains\Webshop\Content\ShopContentItem;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Beheer > Webshop-inhoud (ADR 0138): read everything, save a draft of the site data, the start page, the menu tree or a page, and
 * publish, discard or revert a part. Every answer is the whole state, as in the old app.
 */
final class ShopContentController
{
    /** Actions on a part, with the audit event. */
    private const array ACTIONS = ['publish' => 'webshop.content_published', 'discard' => 'webshop.content_discarded', 'revert' => 'webshop.content_reverted'];

    public function __construct(private readonly ShopContent $content, private readonly ShopContentView $view, private readonly AuditLog $audit) {}

    /** GET /api/webshop/content */
    public function show(): JsonResponse
    {
        return new JsonResponse($this->view->toArray());
    }

    /** PUT /api/webshop/content/site: draft of the blocks; missing fields keep the published value. */
    public function saveSite(SaveShopSiteRequest $request): JsonResponse
    {
        $base = ContentSanitizer::site($this->published(ShopContent::SITE));
        $this->content->saveDraft(ShopContent::SITE, ContentSanitizer::site($request->validated(), $base), $this->actor($request)->id);
        $this->audit->record('webshop.content_saved', $this->actor($request)->id, ['part' => 'blokken']);

        return $this->show();
    }

    /** PUT /api/webshop/content/home: draft of the start page (ADR 0177). */
    public function saveHome(SaveShopHomeRequest $request): JsonResponse
    {
        $starts = $this->content->saveDraft(ShopContent::HOME, HomeBlocks::clean($request->validated(), draft: true), $this->actor($request)->id, self::seen($request));

        return $this->saved($request, $starts, ['part' => 'startpagina']);
    }

    /** PUT /api/webshop/content/menu: draft of the menu tree (a missing head category keeps the published one). */
    public function saveMenu(SaveShopMenuRequest $request): JsonResponse
    {
        $published = $this->published(ShopContent::MENU);
        $base = $published !== null ? ContentSanitizer::tree($published['roots'] ?? null) : null;
        $roots = ContentSanitizer::tree($request->input('roots'), $base, strict: true);
        $this->content->saveDraft(ShopContent::MENU, ['roots' => $roots], $this->actor($request)->id);
        $this->audit->record('webshop.content_saved', $this->actor($request)->id, ['part' => 'menuboom']);

        return $this->show();
    }

    /** PUT /api/webshop/content/pages/{slug}: draft of a page (new or changed). */
    public function savePage(SaveShopPageRequest $request, string $slug): JsonResponse
    {
        $slug = strtolower($slug);
        $starts = $this->content->saveDraft(ShopContent::PAGE_PREFIX.$slug, ContentSanitizer::page($slug, $request->validated(), draft: true), $this->actor($request)->id, self::seen($request));

        return $this->saved($request, $starts, ['part' => 'pagina', 'page' => $slug]);
    }

    /** POST /api/webshop/content/{site|home|menu}/{action} */
    public function act(Request $request, string $part, string $action): JsonResponse
    {
        [$key, $name] = match ($part) {
            'menu' => [ShopContent::MENU, 'menuboom'],
            'home' => [ShopContent::HOME, 'startpagina'],
            default => [ShopContent::SITE, 'blokken'],
        };

        return $this->run($request, $key, $action, ['part' => $name]);
    }

    /** POST /api/webshop/content/pages/{slug}/{action} */
    public function actOnPage(Request $request, string $slug, string $action): JsonResponse
    {
        $slug = strtolower($slug);

        return $this->run($request, ShopContent::PAGE_PREFIX.$slug, $action, ['part' => 'pagina', 'page' => $slug]);
    }

    /** DELETE /api/webshop/content/pages/{slug}: the page goes completely, also from the shop. */
    public function removePage(Request $request, string $slug): JsonResponse
    {
        $slug = strtolower($slug);
        if (! $this->content->removePage($slug)) {
            throw ContentRefused::because('not_found', 'Pagina niet gevonden.');
        }
        $this->audit->record('webshop.page_deleted', $this->actor($request)->id, ['page' => $slug]);

        return $this->show();
    }

    /**
     * The answer to a saved draft of the page editor. It saves every few seconds, so the audit log only gets the start of
     * a draft (and that someone else goes on with it), not every save.
     *
     * @param  array<string, string>  $context
     */
    private function saved(Request $request, bool $starts, array $context): JsonResponse
    {
        if ($starts) {
            $this->audit->record('webshop.content_saved', $this->actor($request)->id, $context);
        }

        return $this->show();
    }

    /** The version the page editor last saw (`seen`, null = none); false when the sender leaves it out and wants no check. */
    private static function seen(Request $request): string|false|null
    {
        if (! $request->exists('seen')) {
            return false;
        }
        $seen = $request->input('seen');

        return is_string($seen) && $seen !== '' ? $seen : null;
    }

    /**
     * @param  array<string, string>  $context
     */
    private function run(Request $request, string $key, string $action, array $context): JsonResponse
    {
        $userId = $this->actor($request)->id;
        $seen = self::seen($request);
        match ($action) {
            'publish' => $this->content->publish($key, $userId, $seen),
            'discard' => $this->content->discard($key, $userId, $seen),
            default => $this->content->revert($key, $userId, $seen),
        };
        $this->audit->record(self::ACTIONS[$action] ?? 'webshop.content_reverted', $userId, $context);

        return $this->show();
    }

    /**
     * The published version of a part, or null.
     *
     * @return array<string, mixed>|null
     */
    private function published(string $key): ?array
    {
        return ShopContentItem::query()->where('key', $key)->first(['id', 'published'])?->published;
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
