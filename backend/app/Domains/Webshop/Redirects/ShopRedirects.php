<?php

namespace App\Domains\Webshop\Redirects;

use App\Domains\Articles\ShopCategoryTree;
use App\Domains\Webshop\CatalogueFeed;
use App\Domains\Webshop\Storefront\Models\ShopCatalogue;
use App\Domains\Webshop\Storefront\Models\ShopPublicContent;
use App\Support\Tenancy\Tenancy;

/**
 * Permanent redirects for shop pages that no longer exist after a merge (Melding: TAK-0194, TAK-0195): the product
 * page of an archived main product goes to the main product it was merged into, the page of a removed category to the
 * page of the category its articles moved to. Redirects that already point at a page that now disappears are repointed,
 * so a visitor never goes through two steps.
 */
final class ShopRedirects
{
    public const string PRODUCT = 'product';

    public const string MAIN_CATEGORY = 'groep';

    public const string CATEGORY = 'categorie';

    /** @var array<string, string>|null */
    private ?array $slugs = null;

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * The address of a redirect: `/product/<slug>/` and so on, with trailing slash.
     *
     * @return string|null The path to go to; null when the old address has no redirect.
     */
    public function pathFor(string $kind, string $slug): ?string
    {
        $redirect = ShopRedirect::query()->where('kind', $kind)->where('from_slug', $slug)->first(['to_kind', 'to_slug']);

        return $redirect === null ? null : '/'.$redirect->to_kind.'/'.rawurlencode($redirect->to_slug).'/';
    }

    /**
     * Records that a page moved. An older redirect to the old page now points at the new page as well, and an older
     * redirect from the new page is dropped (a page that exists again is not redirected anymore).
     */
    public function add(string $kind, string $fromSlug, string $toKind, string $toSlug): void
    {
        if ($kind === $toKind && $fromSlug === $toSlug) {
            return;
        }
        // First drop a redirect from the new page, so repointing cannot make a page redirect to itself.
        ShopRedirect::query()->where('kind', $toKind)->where('from_slug', $toSlug)->delete();
        ShopRedirect::query()->where('to_kind', $kind)->where('to_slug', $fromSlug)->update(['to_kind' => $toKind, 'to_slug' => $toSlug]);
        ShopRedirect::query()->updateOrCreate(['kind' => $kind, 'from_slug' => $fromSlug], ['to_kind' => $toKind, 'to_slug' => $toSlug]);
    }

    /**
     * The slug the shop shows a main product under today, or null when the shop does not show it (not published). The
     * catalogue is built fresh, never from the 30-second page cache, and once per instance: a merge asks for several
     * groups before it archives any of them.
     */
    public function productSlug(string $articleId): ?string
    {
        $this->slugs ??= $this->currentSlugs();

        return $this->slugs[$articleId] ?? null;
    }

    /**
     * Product slug by article id, as the shop builds it now.
     *
     * @return array<string, string>
     */
    private function currentSlugs(): array
    {
        $catalogue = ShopCatalogue::build(app(CatalogueFeed::class)->build(), app(ShopPublicContent::class)->published()['tree']);
        $slugs = [];
        foreach ($catalogue['products'] as $product) {
            if (is_string($product['itemId'] ?? null) && is_string($product['slug'] ?? null)) {
                $slugs[$product['itemId']] = $product['slug'];
            }
        }

        return $slugs;
    }

    /**
     * The menu nodes of the shop by comparable name: its slug and whether it is a main category. The first node with a
     * name wins.
     *
     * @return array<string, array{slug: string, kind: string}>
     */
    public function menuNodes(): array
    {
        $nodes = [];
        $walk = static function (array $level, string $kind) use (&$nodes, &$walk): void {
            foreach ($level as $node) {
                if (! is_array($node)) {
                    continue;
                }
                $name = is_string($node['name'] ?? null) ? $node['name'] : '';
                $slug = is_string($node['slug'] ?? null) ? $node['slug'] : '';
                $key = ShopCategoryTree::mergeKey($name);
                if ($key !== '' && $slug !== '' && ! isset($nodes[$key])) {
                    $nodes[$key] = ['slug' => $slug, 'kind' => $kind];
                }
                $walk(is_array($node['children'] ?? null) ? $node['children'] : [], self::CATEGORY);
            }
        };
        $walk((new ShopCategoryTree)->menuRoots($this->tenancy->id()), self::MAIN_CATEGORY);

        return $nodes;
    }
}
