<?php

namespace App\Domains\Webshop\Storefront\Catalogue;

use App\Domains\Webshop\Storefront\Models\JsValue;
use App\Domains\Webshop\Storefront\Models\PlacePages;
use App\Domains\Webshop\Storefront\Models\ShopKnowledge;
use App\Domains\Webshop\Storefront\Models\ShopLayout;
use App\Domains\Webshop\Storefront\Models\ShopModelSource;
use App\Domains\Webshop\Storefront\Models\ShopPolicyPage;
use App\Domains\Webshop\Storefront\Routes\ShopFileController;

/**
 * The files for search engines and AI search (Melding: TAK-0184): sitemap.xml, llms.txt and the product feed for Google
 * Merchant Center, byte for byte as the old storefront wrote them (sitemapXml, sitemapEntriesOf, llmsTxt and
 * merchantFeedXml in hub/backend/src/webshop/seo.js, infoPagesOf and knowledgeEntriesOf in storefront.js, the
 * description per article of detailsOf in api-storefront-data.js). Pure functions over the catalogue (ShopCatalogue),
 * the published content (ShopPublicContent) and the catalogue feed (CatalogueFeed); the parity test compares them with
 * the old code (tests/Unit/Pariteit/ZoekenEnSeoTest).
 */
final class ShopSeoFiles
{
    /** The name of the shop in the files. */
    public const string SHOP_NAME = 'Aquatechshop.nl';

    /** At most this many addresses in the sitemap (limit of the sitemap format). */
    private const int MAX_SITEMAP_URLS = 50000;

    /** The legal pages every shop has, with their default titles (legal-pages.js). */
    private const array LEGAL_TITLES = ['algemene-voorwaarden' => 'Algemene voorwaarden', 'privacyverklaring' => 'Privacyverklaring', 'cookieverklaring' => 'Cookieverklaring', 'herroepingsrecht' => 'Herroepingsrecht'];

    /** The sections of the knowledge base, in their order (RUBRIEK_TITLES). */
    private const array RUBRIEKEN = ['installatiegidsen', 'tips', 'blog'];

    /** At most this many characters of a description in the feed (Merchant Center allows 5000). */
    private const int MAX_DESCRIPTION = 5000;

    /** The characters of JavaScript's \s. */
    private const string SPACE = JsValue::SPACE;

    /**
     * The fixed pages of the shop (About us, the information pages from Beheer and the legal pages) with slug and title.
     *
     * @param  list<array<string, mixed>>  $pages  The published pages.
     * @param  string  $today  Today (YYYY-MM-DD).
     * @return list<array{slug: string, title: string, description?: string}>
     */
    public static function infoPages(array $pages, string $today = ''): array
    {
        // An address that only redirects is not listed (Melding: TAK-0372).
        $moved = ShopPolicyPage::replacesWithdrawal(ShopPolicyPage::of($pages, $today));
        $own = [];
        foreach ($pages as $page) {
            if (ShopKnowledge::typeOf($page) === 'informatie' && ! ($moved && ($page['slug'] ?? null) === 'herroepingsrecht')) {
                $own[] = ['slug' => JsValue::string($page['slug'] ?? null), 'title' => JsValue::string($page['title'] ?? null), 'description' => JsValue::text($page['description'] ?? null)];
            }
        }
        $ownSlugs = array_column($own, 'slug');
        $legal = [];
        foreach (self::LEGAL_TITLES as $slug => $title) {
            if (! in_array($slug, $ownSlugs, true) && ! ($moved && $slug === 'herroepingsrecht')) {
                $legal[] = ['slug' => $slug, 'title' => $title];
            }
        }

        return [...(in_array('over-ons', $ownSlugs, true) ? [] : [['slug' => 'over-ons', 'title' => 'Over ons']]), ...$own, ...$legal];
    }

    /**
     * The addresses of the knowledge base for the sitemap: the overviews (only with content), the articles and the
     * landing pages.
     *
     * @param  list<array<string, mixed>>  $pages  The published pages.
     * @return list<array{path: string}>
     */
    public static function knowledgeEntries(array $pages, string $today): array
    {
        $articles = ShopKnowledge::articles($pages, $today);
        $landings = ShopKnowledge::landings($pages, $today);
        $entries = $articles !== [] ? [['path' => 'kennisbank/']] : [];
        foreach (self::RUBRIEKEN as $rubriek) {
            foreach ($articles as $article) {
                if (($article['rubriek'] ?? null) === $rubriek) {
                    $entries[] = ['path' => 'kennisbank/'.$rubriek.'/'];
                    break;
                }
            }
        }
        if ($landings !== []) {
            $entries[] = ['path' => 'advies/'];
        }
        foreach ([...$articles, ...$landings] as $page) {
            $entries[] = ['path' => ShopLayout::pagePath($page)];
        }
        // Only the places that search engines may show (ADR 0178), and the overview once there is one.
        foreach (PlacePages::listed($pages) as $index => $page) {
            array_push($entries, ...($index === 0 ? [['path' => PlacePages::PATH]] : []), ...[['path' => ShopLayout::pagePath($page)]]);
        }

        return $entries;
    }

    /**
     * The packagings for everyone per article code (publicPackagingsOf): the sitemap lists their pages.
     *
     * @param  array<string, mixed>  $feed  The catalogue feed.
     * @return array<string, list<string>> Per article code the packaging codes.
     */
    public static function publicPackagings(array $feed): array
    {
        $result = [];
        foreach (self::maps($feed['articles'] ?? null) as $article) {
            $open = [];
            foreach (self::maps($article['packagings'] ?? null) as $packaging) {
                if (($packaging['audience'] ?? null) === 'iedereen') {
                    $open[] = JsValue::string($packaging['code'] ?? null);
                }
            }
            if ($open !== []) {
                $result[JsValue::string($article['code'] ?? null)] = $open;
            }
        }

        return $result;
    }

    /**
     * The description per article code as the shop shows it (detailsOf, only the description): the article's own,
     * else that of its artikelgroep; a group code gives the group's own.
     *
     * @param  array<string, mixed>  $feed  The catalogue feed.
     * @return array<string, string>
     */
    public static function descriptions(array $feed): array
    {
        $groupDescriptions = [];
        foreach (self::maps($feed['groups'] ?? null) as $group) {
            $groupDescriptions[JsValue::string($group['id'] ?? null)] = self::sanitizeDescription(JsValue::text($group['description'] ?? null));
        }
        $result = [];
        foreach (self::maps($feed['articles'] ?? null) as $article) {
            $groupId = JsValue::truthy($article['group_id'] ?? null) ? JsValue::string($article['group_id']) : null;
            $own = self::sanitizeDescription(JsValue::text($article['description'] ?? null));
            $fallback = $groupId !== null ? ($groupDescriptions[$groupId] ?? null) : null;
            $result[JsValue::string($article['code'] ?? null)] = $own !== '' ? $own : ($fallback ?? '');
        }
        foreach (self::maps($feed['groups'] ?? null) as $group) {
            $result[JsValue::string($group['code'] ?? null)] = $groupDescriptions[JsValue::string($group['id'] ?? null)];
        }

        return $result;
    }

    /**
     * The brand per article code, a sub-article without one has that of its artikelgroep (Melding: TAK-0462). Codes without a
     * brand are left out.
     *
     * @param  array<string, mixed>  $feed  The catalogue feed.
     * @return array<string, string>
     */
    public static function brands(array $feed): array
    {
        $groupBrands = [];
        $result = [];
        foreach (self::maps($feed['groups'] ?? null) as $group) {
            $groupBrands[JsValue::string($group['id'] ?? null)] = JsValue::trim(JsValue::text($group['brand'] ?? null));
        }
        foreach (self::maps($feed['articles'] ?? null) as $article) {
            $own = JsValue::trim(JsValue::text($article['brand'] ?? null));
            $brand = $own !== '' ? $own : ($groupBrands[JsValue::text($article['group_id'] ?? null)] ?? '');
            if ($brand !== '') {
                $result[JsValue::string($article['code'] ?? null)] = $brand;
            }
        }

        return $result;
    }

    /**
     * The barcode per article code: only a real GTIN (8, 12, 13 or 14 digits with the right check digit), because Google
     * refuses an article with a wrong one.
     *
     * @param  array<string, mixed>  $feed  The catalogue feed.
     * @return array<string, string>
     */
    public static function gtins(array $feed): array
    {
        $result = [];
        foreach (self::maps($feed['articles'] ?? null) as $article) {
            $ean = JsValue::trim(JsValue::text($article['ean'] ?? null));
            if (self::isGtin($ean)) {
                $result[JsValue::string($article['code'] ?? null)] = $ean;
            }
        }

        return $result;
    }

    /** Whether a barcode is a GTIN: from the right the digits count three times and once in turn, up to a multiple of ten. */
    private static function isGtin(string $ean): bool
    {
        if (preg_match('/^(\d{8}|\d{12,14})$/D', $ean) !== 1 || (int) $ean === 0) {
            return false;
        }
        $sum = 0;
        foreach (str_split(strrev($ean)) as $position => $digit) {
            $sum += (int) $digit * ($position % 2 === 1 ? 3 : 1);
        }

        return $sum % 10 === 0;
    }

    /**
     * All pages for the sitemap: start page, main categories, categories with products, the fixed pages, products and
     * subartikelen (with their packagings for everyone).
     *
     * @param  array<string, mixed>  $catalogue  The catalogue (ShopCatalogue::build).
     * @param  list<array{slug: string, title: string, description?: string}>  $pages  The fixed pages (infoPages).
     * @param  array<string, list<string>>  $packagings  Per article code the packaging codes (publicPackagings).
     * @return list<array{path: string, lastModified?: string}>
     */
    public static function sitemapEntries(array $catalogue, array $pages, array $packagings): array
    {
        $entries = [['path' => '']];
        foreach (self::maps($catalogue['groups'] ?? null) as $group) {
            $entries[] = ['path' => 'groep/'.JsValue::string($group['slug'] ?? null).'/'];
        }
        foreach (self::maps($catalogue['categories'] ?? null) as $category) {
            if (! JsValue::truthy($category['hidden'] ?? null) && is_numeric($category['count'] ?? null) && $category['count'] > 0) {
                $entries[] = ['path' => 'categorie/'.JsValue::string($category['slug'] ?? null).'/'];
            }
        }
        $entries[] = ['path' => 'contact/'];
        foreach ($pages as $page) {
            $entries[] = ['path' => $page['slug'] === 'over-ons' ? 'over-ons/' : 'pagina/'.$page['slug'].'/'];
        }
        foreach ([...self::maps($catalogue['products'] ?? null), ...self::maps($catalogue['subItemProducts'] ?? null)] as $product) {
            $slug = JsValue::string($product['slug'] ?? null);
            $updated = JsValue::text($product['updatedAt'] ?? null);
            $entries[] = ['path' => 'product/'.$slug.'/', 'lastModified' => $updated];
            foreach ($packagings[JsValue::string($product['code'] ?? null)] ?? [] as $packCode) {
                $entries[] = ['path' => 'product/'.$slug.'/'.ShopFileController::uriComponent(JsValue::lower($packCode)).'/', 'lastModified' => $updated];
            }
        }

        return $entries;
    }

    /**
     * The sitemap in XML.
     *
     * @param  list<array{path: string, lastModified?: string}>  $entries  The pages (sitemapEntries, knowledgeEntries).
     * @param  string  $baseUrl  The web address of the shop, with a slash at the end.
     */
    public static function sitemapXml(array $entries, string $baseUrl): string
    {
        $urls = [];
        foreach (array_slice($entries, 0, self::MAX_SITEMAP_URLS) as $entry) {
            $modified = $entry['lastModified'] ?? '';
            $urls[] = '  <url><loc>'.self::escapeXml(ShopLayout::absoluteUrl($baseUrl, $entry['path'])).'</loc>'.($modified !== '' ? '<lastmod>'.self::escapeXml($modified).'</lastmod>' : '').'</url>';
        }

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n".implode("\n", $urls)."\n</urlset>\n";
    }

    /**
     * llms.txt: a short summary in Markdown for AI search, with who we are and where the main pages are.
     *
     * @param  array<mixed>  $site  The site content from Beheer (contact, footer).
     * @param  list<array<string, mixed>>  $groups  The main categories of the catalogue.
     * @param  list<array{slug: string, title: string, description?: string}>  $pages  The fixed pages (infoPages).
     * @param  bool  $places  Whether there are place pages for search engines; then their overview is listed.
     */
    public static function llmsTxt(string $baseUrl, array $site, array $groups, array $pages, bool $places = false): string
    {
        $contact = is_array($site['contact'] ?? null) ? $site['contact'] : [];
        $footer = is_array($site['footer'] ?? null) ? $site['footer'] : [];
        $about = JsValue::truthy($footer['about'] ?? null) ? JsValue::string($footer['about']) : self::SHOP_NAME.' is de webshop van AquaTech Service.';
        $details = [];
        foreach (['address' => 'Adres', 'phone' => 'Telefoon', 'email' => 'E-mail', 'kvk' => 'KvK'] as $field => $label) {
            if (JsValue::truthy($contact[$field] ?? null)) {
                $details[] = '- '.$label.': '.JsValue::string($contact[$field]);
            }
        }
        $categories = [];
        foreach ($groups as $group) {
            $count = $group['count'] ?? null;
            $intro = '';
            if (JsValue::truthy($group['intro'] ?? null)) {
                $text = (string) preg_replace('/<\/(p|li|h[1-6])>/i', ' ', JsValue::string($group['intro']));
                $text = JsValue::trim(JsValue::squash((string) preg_replace('/<[^>]*>/', '', $text)));
                $intro = '. '.JsValue::slice($text, 160);
            }
            $categories[] = '- ['.JsValue::string($group['name'] ?? null).']('.ShopLayout::absoluteUrl($baseUrl, 'groep/'.JsValue::string($group['slug'] ?? null).'/').'): '
                .JsValue::string($count).' '.($count === 1 ? 'product' : 'producten').$intro;
        }
        $information = [];
        foreach ($pages as $page) {
            $description = $page['description'] ?? '';
            $information[] = '- ['.$page['title'].']('.ShopLayout::absoluteUrl($baseUrl, $page['slug'] === 'over-ons' ? 'over-ons/' : 'pagina/'.$page['slug'].'/').')'
                .($description !== '' ? ': '.JsValue::trim(JsValue::squash($description)) : '');
        }

        if ($places) {
            $information[] = '- ['.PlacePages::OVERVIEW_TITLE.']('.ShopLayout::absoluteUrl($baseUrl, PlacePages::PATH).')';
        }

        return '# '.self::SHOP_NAME."\n\n> ".$about."\n\n## Bedrijf\n\n".implode("\n", $details)."\n\n## Productgroepen\n\n".implode("\n", $categories)
            ."\n\n## Informatie\n\n".implode("\n", $information)."\n\n## Voor machines\n\n- [Sitemap](".ShopLayout::absoluteUrl($baseUrl, 'sitemap.xml').")\n- [Productfeed]("
            .ShopLayout::absoluteUrl($baseUrl, 'productfeed.xml').")\n";
    }

    /**
     * The product feed for Google Merchant Center (RSS 2.0 with g: fields): every article with a picture, every
     * subartikel on its own.
     *
     * @param  list<array<string, mixed>>  $products  The products of the catalogue.
     * @param  list<array<string, mixed>>  $groups  The main categories (for product_type).
     * @param  array<string, string>  $descriptions  The description per article code (descriptions).
     * @param  array<string, string>  $brands  The brand per article code (brands).
     * @param  array<string, string>  $gtins  The barcode per article code (gtins).
     */
    public static function merchantFeedXml(string $baseUrl, array $products, array $groups, array $descriptions, array $brands = [], array $gtins = []): string
    {
        $groupName = [];
        foreach ($groups as $group) {
            $groupName[JsValue::string($group['slug'] ?? null)] = $group['name'] ?? null;
        }
        $items = [];
        $add = static function (string $id, string $title, mixed $slug, mixed $image, mixed $priceIncl, bool $inStock, array $product, ?string $groupId) use ($baseUrl, $groupName, $descriptions, $brands, $gtins, &$items): void {
            $imageUrl = self::imageUrlOf($baseUrl, $image);
            if ($imageUrl === '') {
                return;
            }
            $type = implode(' > ', array_map(JsValue::string(...), array_filter([$groupName[JsValue::string($product['groupSlug'] ?? null)] ?? null, $product['categoryName'] ?? null], JsValue::truthy(...))));
            $description = $descriptions[$id] ?? $descriptions[JsValue::string($product['code'] ?? null)] ?? '';
            $items[] = "    <item>\n      <g:id>".self::escapeXml($id)."</g:id>\n      <title>".self::escapeXml(JsValue::slice($title, 150))."</title>\n      <description>"
                .self::escapeXml(self::feedDescription($description, $title.' (artikelnummer '.$id.') van '.self::SHOP_NAME.'.'))."</description>\n      <link>"
                .self::escapeXml(ShopLayout::absoluteUrl($baseUrl, 'product/'.JsValue::string($slug).'/'))."</link>\n      <g:image_link>".self::escapeXml($imageUrl)
                ."</g:image_link>\n      <g:availability>".($inStock ? 'in_stock' : 'out_of_stock')."</g:availability>\n      <g:price>".self::fixed2($priceIncl)
                ." EUR</g:price>\n      <g:condition>new</g:condition>\n      ".(isset($gtins[$id]) ? '<g:gtin>'.$gtins[$id].'</g:gtin>' : '<g:identifier_exists>no</g:identifier_exists>')
                .(isset($brands[$id]) ? "\n      <g:brand>".self::escapeXml($brands[$id]).'</g:brand>' : '')
                .($type !== '' ? "\n      <g:product_type>".self::escapeXml($type).'</g:product_type>' : '')
                .($groupId !== null && $groupId !== '' ? "\n      <g:item_group_id>".self::escapeXml($groupId).'</g:item_group_id>' : '')."\n    </item>";
        };
        foreach ($products as $product) {
            $subItems = self::maps($product['subItems'] ?? null);
            if ($subItems !== []) {
                foreach ($subItems as $subItem) {
                    $add(JsValue::string($subItem['code'] ?? null), JsValue::string($product['name'] ?? null).' – '.JsValue::string($subItem['label'] ?? null), $subItem['slug'] ?? null,
                        JsValue::truthy($subItem['image'] ?? null) ? $subItem['image'] : ($product['image'] ?? null), $subItem['priceIncl'] ?? null, JsValue::truthy($subItem['inStock'] ?? null), $product, JsValue::string($product['code'] ?? null));
                }
            } else {
                $add(JsValue::string($product['code'] ?? null), JsValue::string($product['name'] ?? null), $product['slug'] ?? null, $product['image'] ?? null, $product['priceIncl'] ?? null, JsValue::truthy($product['inStock'] ?? null), $product, null);
            }
        }

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<rss version=\"2.0\" xmlns:g=\"http://base.google.com/ns/1.0\">\n  <channel>\n    <title>".self::escapeXml(self::SHOP_NAME)
            ."</title>\n    <link>".self::escapeXml($baseUrl)."</link>\n    <description>".self::escapeXml('Productfeed van '.self::SHOP_NAME)."</description>\n"
            .implode("\n", $items)."\n  </channel>\n</rss>\n";
    }

    /** Text made safe for XML (escapeXml in seo.js). */
    public static function escapeXml(string $value): string
    {
        return strtr($value, ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;', "'" => '&apos;']);
    }

    /** The full address of a product picture: an own picture (own:<id>) is the shop's, else the https address itself. */
    public static function imageUrlOf(string $baseUrl, mixed $image): string
    {
        $text = JsValue::text($image);
        if (str_starts_with($text, 'own:')) {
            return ShopLayout::absoluteUrl($baseUrl, 'artikelfoto/'.substr($text, 4));
        }

        return preg_match('/^https:\/\//', $text) === 1 ? $text : '';
    }

    /**
     * The description of an article as the shop keeps it (sanitizeDescription in item-details.js): no control
     * characters, single spaces, at most one empty line, at most 5000 characters.
     */
    public static function sanitizeDescription(string $raw): string
    {
        $text = (string) preg_replace('/\r\n?/', "\n", mb_scrub($raw, 'UTF-8'));
        $text = (string) preg_replace('/[\x{0000}-\x{0009}\x{000b}-\x{001f}\x{007f}]/u', ' ', $text);
        $lines = array_map(static fn (string $line): string => JsValue::trim((string) preg_replace('/ {2,}/', ' ', $line)), explode("\n", $text));
        $text = (string) preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines));

        return JsValue::slice(JsValue::trim($text), self::MAX_DESCRIPTION);
    }

    /**
     * The description in the feed: the text without layout marks (DescriptionFormat.toPlain) on one line, else the
     * short default text.
     */
    private static function feedDescription(string $description, string $fallback): string
    {
        if ($description === '') {
            return $fallback;
        }
        // JavaScript's ^ with the m flag also starts a line after \r, U+2028 and U+2029.
        $lineStart = '(?:\A|(?<=[\n\r\x{2028}\x{2029}]))';
        $plain = (string) preg_replace('/'.$lineStart.'#{2,3}['.self::SPACE.']+/u', '', $description);
        $plain = (string) preg_replace('/'.$lineStart.'[*-]['.self::SPACE.']+/u', "\u{2022} ", $plain);
        $plain = (string) preg_replace('/\*\*(?=[^'.self::SPACE.'])([^\n\r\x{2028}\x{2029}]+?)\*\*/u', '$1', $plain);
        $text = JsValue::trim(JsValue::squash($plain));

        return $text !== '' ? JsValue::slice($text, self::MAX_DESCRIPTION) : $fallback;
    }

    /** Number(value).toFixed(2) for a price in euros. */
    private static function fixed2(mixed $value): string
    {
        $number = is_numeric($value) ? (float) $value : NAN;

        return is_nan($number) ? 'NaN' : number_format($number, 2, '.', '');
    }

    /**
     * The objects of a list (anything else counts as empty).
     *
     * @return list<array<string, mixed>>
     */
    private static function maps(mixed $value): array
    {
        /** @var list<array<string, mixed>> */
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    /** Today in Europe/Amsterdam, as the storefront decides which pages are published. */
    public static function today(): string
    {
        return ShopModelSource::today();
    }
}
