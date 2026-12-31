<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Webshop\Content\ContentSanitizer;
use App\Domains\Webshop\ShippingSettings;

/**
 * The parts every shop page model has (Melding: TAK-0183): the layout (header, menu, footer) and the head (title,
 * description, noindex, canonical, OpenGraph, JSON-LD). A port of layoutModelOf and headModelOf in
 * hub/backend/src/webshop/storefront-vue-model.js with the footer columns of storefront-knowledge-core.js; the contract is
 * frontend/shop/model.ts. Only what the visitor may see goes in: `can` and the shop flags come from the server.
 *
 * @phpstan-import-type Flags from ShopPageState
 * @phpstan-import-type Content from ShopPublicContent
 */
final class ShopLayout
{
    /** The shop name in titles and JSON-LD. */
    public const string SHOP_NAME = 'Aquatechshop.nl';

    /** Payment methods the footer can show, in this order. */
    private const array FOOTER_METHODS = ['ideal' => 'iDEAL', 'creditcard' => 'Creditcard', 'bancontact' => 'Bancontact', 'paypal' => 'PayPal', 'applepay' => 'Apple Pay', 'banktransfer' => 'Overboeking', 'bitcoin' => 'Bitcoin'];

    /** The legal pages with their default titles (legal-pages.js). */
    private const array LEGAL_TITLES = ['algemene-voorwaarden' => 'Algemene voorwaarden', 'privacyverklaring' => 'Privacyverklaring', 'cookieverklaring' => 'Cookieverklaring', 'herroepingsrecht' => 'Herroepingsrecht'];

    /** Names of the knowledge base sections, in the order of the footer. */
    public const array RUBRIEK_TITLES = ['installatiegidsen' => 'Installatiegidsen', 'tips' => 'Tips', 'blog' => 'Blog'];

    /** Pages with a fixed place in the footer or under Over ons; they do not come in a column again. */
    private const array FIXED_SLUGS = ['over-ons', 'algemene-voorwaarden', 'privacyverklaring', 'cookieverklaring', 'herroepingsrecht', ShopPolicyPage::SLUG];

    /**
     * The layout part of a page model.
     *
     * @param  Content  $content  The published content.
     * @param  Flags  $shop  The shop flags of this visitor.
     * @param  list<array<string, mixed>>  $groups  The main categories of the catalogue.
     * @param  bool  $plannerOn  Whether the planner link is shown in the menu.
     * @param  string  $version  The shop version (asset addresses).
     * @param  string  $today  Today in Europe/Amsterdam (YYYY-MM-DD), for pages with a publication date.
     * @return array<string, mixed>
     */
    public static function layout(array $content, array $shop, array $groups, bool $plannerOn, string $version, string $today): array
    {
        $site = $content['site'];
        $pages = $content['pages'];
        $keys = $shop['footerMethods'];
        $notice = is_array($site['notice'] ?? null) ? $site['notice'] : [];
        $contact = is_array($site['contact'] ?? null) ? $site['contact'] : [];
        $footer = is_array($site['footer'] ?? null) ? $site['footer'] : [];
        $legal = [];
        $policy = ShopPolicyPage::of($pages, $today, $shop['coolingOffDays'] ?? ShopPolicyPage::DEFAULT_DAYS);
        foreach (self::LEGAL_TITLES as $slug => $title) {
            // The right of withdrawal is a part of the page about shipping and returns once it is filled in there (Melding: TAK-0372).
            if ($slug === 'herroepingsrecht' && ShopPolicyPage::replacesWithdrawal($policy)) {
                continue;
            }
            $own = null;
            foreach ($pages as $page) {
                if ($page['slug'] === $slug) {
                    $own = $page;
                    break;
                }
            }
            $legal[] = ['slug' => $slug, 'title' => $own !== null ? $own['title'] : $title];
        }

        return [
            'version' => $version,
            'year' => (int) substr($today, 0, 4),
            'plannerOn' => $plannerOn,
            // What this visitor may do or see, decided here from the session: pages only hide or show by these keys.
            'can' => ['beheer' => $shop['staff'], 'stock' => $shop['canStock'], 'businessPrices' => $shop['business'], 'wholesale' => $shop['wholesale']],
            'shop' => [
                'ordering' => $shop['ordering'], 'cartCount' => $shop['cartCount'], 'business' => $shop['business'],
                'exclVat' => $shop['exclVat'], 'staff' => $shop['staff'], 'canStock' => $shop['canStock'], 'wholesale' => $shop['wholesale'],
                'analytics' => $shop['analytics'], 'clarity' => $shop['clarity'], 'captcha' => $shop['captcha'],
                // Only when the shop advertises (Melding: TAK-0596).
                ...(ShopPageState::advertises($shop) ? ['ads' => $shop['ads'] ?? '', 'tagManager' => $shop['tagManager'] ?? ''] : []),
            ],
            // null = the fixed picture of payment methods; otherwise the chosen methods with their names.
            'payments' => $keys === null ? null : array_values(array_map(static fn (string $key): array => ['key' => $key, 'name' => self::FOOTER_METHODS[$key]], array_filter($keys, static fn (string $key): bool => isset(self::FOOTER_METHODS[$key])))),
            'site' => [
                'notice' => ['enabled' => (bool) ($notice['enabled'] ?? false), 'text' => self::text($notice['text'] ?? ''), 'color' => self::text($notice['color'] ?? '')],
                'contact' => ['phone' => self::text($contact['phone'] ?? ''), 'kvk' => self::text($contact['kvk'] ?? ''), 'address' => self::text($contact['address'] ?? ''), 'email' => self::text($contact['email'] ?? '')],
                'footer' => ['about' => self::text($footer['about'] ?? '')],
            ],
            'menuPages' => array_values(array_map(static fn (array $page): array => ['slug' => $page['slug'], 'title' => $page['title']], array_filter($pages, static fn (array $page): bool => ($page['menu'] ?? false) === true && $page['slug'] !== 'over-ons'))),
            'footerColumns' => self::footerColumns($pages, $today),
            'legalLinks' => $legal,
            // Only when it differs from the page Herroepingsrecht with 14 days, which the pages use without it.
            ...(ShopPolicyPage::isDefault($policy) ? [] : ['policy' => $policy]),
            // Only when it differs from the standard text, which the pages use without it (Melding: TAK-0633).
            ...(($shop['leadHelp'] ?? ShippingSettings::LEAD_HELP) === ShippingSettings::LEAD_HELP ? [] : ['leadHelp' => $shop['leadHelp']]),
            'groups' => array_map(static fn (array $group): array => ['slug' => $group['slug'], 'name' => $group['name'], 'categories' => self::menuTree(self::maps($group['categories'] ?? null))], $groups),
        ];
    }

    /**
     * The head data of a page (seoHead): title, description, noindex and, once the shop is open for search engines,
     * canonical, OpenGraph and JSON-LD.
     *
     * @param  Flags  $shop  The shop flags of this visitor.
     * @param  array{title: string, description: string, canonicalPath: string|null, ogImage: string, ogType: string, jsonLd: list<mixed>}  $input  The page data.
     * @param  string  $version  The shop version (logo address).
     * @return array<string, mixed>
     */
    public static function head(array $shop, array $input, string $version): array
    {
        $noindex = $input['canonicalPath'] === null || ! $shop['indexing'];
        if ($shop['baseUrl'] === '' || $noindex) {
            return ['title' => $input['title'], 'description' => $input['description'], 'noindex' => $noindex, 'seo' => null];
        }
        $url = self::absoluteUrl($shop['baseUrl'], $input['canonicalPath']);
        $image = $input['ogImage'] !== '' ? $input['ogImage'] : self::absoluteUrl($shop['baseUrl'], 'assets/aquatechshop-logo.png?v='.$version);
        $items = array_values(array_filter($input['jsonLd'], static fn (mixed $item): bool => $item !== null && $item !== false && $item !== ''));
        $json = '';
        if ($items !== []) {
            $json = str_replace(['<', "\u{2028}", "\u{2029}"], ['\\u003c', '', ''], (string) json_encode(count($items) === 1 ? $items[0] : $items, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }

        return ['title' => $input['title'], 'description' => $input['description'], 'noindex' => $noindex, 'seo' => ['url' => $url, 'ogType' => $input['ogType'], 'image' => $image, 'twitterCard' => $input['ogImage'] !== '' ? 'summary_large_image' : 'summary', 'jsonLd' => $json]];
    }

    /**
     * The links in the footer columns (footerColumns in storefront-knowledge-core.js): advice and the knowledge base
     * sections that have articles, then the pages the admin put in a column.
     *
     * @param  list<array<string, mixed>>  $pages
     * @return array<string, list<array{path: string, label: string}>>
     */
    public static function footerColumns(array $pages, string $today): array
    {
        $columns = ['kennisbank' => [], 'klantenservice' => [], 'account' => [], 'over-ons' => []];
        $shown = static fn (array $page): bool => ($page['publishedOn'] ?? '') === '' || strcmp(self::text($page['publishedOn']), $today) <= 0;
        $type = static fn (array $page): string => in_array($page['type'] ?? null, ['artikel', 'landing'], true) ? $page['type'] : 'informatie';
        foreach ($pages as $page) {
            if ($type($page) === 'landing' && $shown($page)) {
                $columns['kennisbank'][] = ['path' => 'advies/', 'label' => 'Advies'];
                break;
            }
        }
        foreach (self::RUBRIEK_TITLES as $rubriek => $label) {
            foreach ($pages as $page) {
                if ($type($page) === 'artikel' && $shown($page) && ($page['rubriek'] ?? null) === $rubriek) {
                    $columns['kennisbank'][] = ['path' => 'kennisbank/'.$rubriek.'/', 'label' => $label];
                    break;
                }
            }
        }
        $listed = array_values(array_filter($pages, static fn (array $page): bool => isset($columns[self::text($page['column'] ?? '')]) && ! in_array($page['slug'], self::FIXED_SLUGS, true) && $shown($page)));
        usort($listed, static fn (array $left, array $right): int => (($left['order'] ?? 100) <=> ($right['order'] ?? 100)) ?: ShopCatalogue::compare(self::text($left['title'] ?? ''), self::text($right['title'] ?? '')));
        foreach ($listed as $page) {
            $label = ShopKnowledge::typeOf($page) === ContentSanitizer::PLACE_TEMPLATE ? PlacePages::OVERVIEW_TITLE : self::text($page['title'] ?? '');
            $columns[self::text($page['column'])][] = ['path' => self::pagePath($page), 'label' => $label];
        }

        return $columns;
    }

    /**
     * The address of a page below the shop root (pagePathOf).
     *
     * @param  array<string, mixed>  $page
     */
    public static function pagePath(array $page): string
    {
        $type = in_array($page['type'] ?? null, ['artikel', 'landing'], true) ? $page['type'] : 'informatie';
        if ($type === 'artikel') {
            $rubriek = self::text($page['rubriek'] ?? '');

            return 'kennisbank/'.(isset(self::RUBRIEK_TITLES[$rubriek]) ? $rubriek : 'tips').'/'.self::text($page['slug'] ?? '').'/';
        }
        if ($type === 'landing') {
            return 'advies/'.self::text($page['slug'] ?? '').'/';
        }

        // The template of the place pages stands for the overview of all places.
        if (in_array($page['type'] ?? null, [ContentSanitizer::PLACE, ContentSanitizer::PLACE_TEMPLATE], true)) {
            return PlacePages::PATH.($page['type'] === ContentSanitizer::PLACE ? self::text($page['slug'] ?? '').'/' : '');
        }

        return $page['slug'] === 'over-ons' ? 'over-ons/' : 'pagina/'.self::text($page['slug'] ?? '').'/';
    }

    /** The full address of a path below the shop root (Seo.absoluteUrl). */
    public static function absoluteUrl(string $baseUrl, string $path): string
    {
        return $baseUrl.ltrim($path, '/');
    }

    /**
     * The menu tree without counts or images: only what the menu draws.
     *
     * @param  list<array<mixed>>  $categories
     * @return list<array{slug: mixed, name: mixed, hidden: bool, children: list<mixed>}>
     */
    private static function menuTree(array $categories): array
    {
        return array_map(static fn (array $category): array => ['slug' => $category['slug'] ?? null, 'name' => $category['name'] ?? null, 'hidden' => (bool) ($category['hidden'] ?? false), 'children' => self::menuTree(self::maps($category['children'] ?? null))], $categories);
    }

    /**
     * The objects of a list (anything else counts as empty).
     *
     * @return list<array<mixed>>
     */
    private static function maps(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    /** A text value of the content (empty for anything else). */
    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : (is_int($value) || is_float($value) ? (string) $value : '');
    }
}
