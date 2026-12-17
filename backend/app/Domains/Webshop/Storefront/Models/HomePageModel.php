<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Webshop\Content\ContentDefaults;

/**
 * The view model of the shop home page (Melding: TAK-0183): a port of hub/backend/src/webshop/storefront-vue-home-model.js
 * with the company data for search engines (organizationJsonLd in seo.js). Which blocks, products and banners, the image
 * variants and the head data; paths of images and links are root-less.
 *
 * @phpstan-import-type Flags from ShopPageState
 * @phpstan-import-type Content from ShopPublicContent
 */
final class HomePageModel
{
    /**
     * The model.
     *
     * @param  array{content: Content, shop: Flags, catalogue: array<string, mixed>, plannerOn: bool, version: string, today: string}  $input  The page inputs.
     * @return array<string, mixed>
     */
    public static function of(array $input): array
    {
        $site = $input['content']['site'];
        $shop = $input['shop'];
        $catalogue = $input['catalogue'];
        $version = $input['version'];
        $hero = self::map($site['hero'] ?? null);
        $groups = ShopKnowledge::listOf($catalogue['groups'] ?? null);
        $products = ShopKnowledge::listOf($catalogue['products'] ?? null);
        $bestsellers = ShopKnowledge::listOf($catalogue['bestsellers'] ?? null);
        $featured = ShopKnowledge::listOf($catalogue['featured'] ?? null);
        $first = $groups[0] ?? null;
        $heroButton = JsValue::text($hero['button'] ?? null);
        if ($heroButton === '') {
            $heroButton = JsValue::truthy($hero['title'] ?? null) && $first !== null ? 'Bekijk '.JsValue::lower(JsValue::string($first['name'] ?? null)) : '';
        }
        $shareImage = $shop['baseUrl'] !== '' ? self::shareImage($shop['baseUrl'], $hero['image'] ?? null, $version) : '';
        $base = [
            'layout' => ShopLayout::layout($input['content'], $shop, $groups, $input['plannerOn'], $version, $input['today']),
            'head' => [...ShopLayout::head($shop, [
                'title' => ShopLayout::SHOP_NAME.' – alles voor uw tuinberegening',
                'description' => 'Sproeiers, druppelslang, leidingen en pompen voor tuinberegening van AquaTech Service.',
                'canonicalPath' => '', 'ogImage' => $shareImage, 'ogType' => 'website',
                'jsonLd' => $shop['baseUrl'] !== '' ? self::organizationJsonLd($site, $shop['baseUrl'], $shareImage) : [],
            ], $version), 'events' => ''],
            'canonical' => true,
            'root' => '',
        ];
        $heroModel = [
            'image' => ShopImages::picture($hero['image'] ?? null, $version),
            'defaultImage' => ($hero['image'] ?? null) === (self::map(ContentDefaults::site()['hero'] ?? null)['image'] ?? null),
            'title' => JsValue::text($hero['title'] ?? null),
            'text' => JsValue::text($hero['text'] ?? null),
            'button' => $heroButton,
            'href' => self::linkOf($hero['link'] ?? null, $first !== null ? 'groep/'.JsValue::string($first['slug'] ?? null).'/' : ''),
        ];
        if ($products === []) {
            return [...$base, 'scripts' => ['subItems' => false, 'productCards' => false], 'page' => ['kind' => 'home', 'empty' => true, 'hero' => $heroModel]];
        }

        $tiles = array_map(static function (array $group) use ($products): array {
            $showcase = self::showcase($group, $products);

            return ['slug' => $group['slug'] ?? null, 'name' => $group['name'] ?? null, 'image' => $showcase !== null ? JsValue::string($showcase['image'] ?? null) : ''];
        }, $groups);
        $cardsOf = static fn (array $list): array => array_map(static fn (array $product): array => ShopCards::listCard($product, $shop), ShopKnowledge::listOf($list));
        $popular = $bestsellers !== [] && $featured !== []
            ? ['mode' => 'tabs', 'best' => $cardsOf($bestsellers), 'featured' => $cardsOf($featured)]
            : ($featured !== [] ? ['mode' => 'single', 'best' => [], 'featured' => $cardsOf($featured)] : ['mode' => 'none', 'best' => [], 'featured' => []]);
        $bannerBlock = self::map($site['banners'] ?? null);
        $bannerItems = ShopKnowledge::listOf($bannerBlock['items'] ?? null);
        $banners = JsValue::truthy($bannerBlock['enabled'] ?? null) && $bannerItems !== []
            ? array_map(static fn (array $item): array => ['href' => self::linkOf($item['link'] ?? null, ''), 'image' => ShopImages::picture($item['image'] ?? null, $version), 'title' => JsValue::text($item['title'] ?? null), 'button' => JsValue::text($item['button'] ?? null)], $bannerItems)
            : [];
        $byCode = ShopKnowledge::byCode($catalogue);
        $columnBlock = self::map($site['columns'] ?? null);
        $columns = [];
        if (JsValue::truthy($columnBlock['enabled'] ?? null)) {
            foreach (ShopKnowledge::listOf($columnBlock['items'] ?? null) as $column) {
                $group = null;
                foreach ($groups as $candidate) {
                    if (($candidate['slug'] ?? null) === ($column['group'] ?? null)) {
                        $group = $candidate;
                        break;
                    }
                }
                $codes = is_array($column['codes'] ?? null) ? $column['codes'] : [];
                if ($codes !== []) {
                    $items = [];
                    foreach ($codes as $code) {
                        $product = $byCode[JsValue::string($code)] ?? null;
                        if ($product !== null && JsValue::truthy($product['image'] ?? null)) {
                            $items[] = $product;
                        }
                    }
                } else {
                    $items = $group !== null ? array_slice(array_values(array_filter($products, static fn (array $product): bool => ($product['groupSlug'] ?? null) === ($group['slug'] ?? null) && JsValue::truthy($product['image'] ?? null))), 0, 3) : [];
                }
                $columns[] = ['title' => $column['title'] ?? null, 'group' => $group !== null ? $group['slug'] ?? null : '', 'rows' => array_map(static fn (array $product): array => ShopCards::pickItem($product, $shop['business']), $items)];
            }
        }
        $benefitBlock = self::map($site['benefits'] ?? null);
        $benefitItems = ShopKnowledge::listOf($benefitBlock['items'] ?? null);
        $benefits = JsValue::truthy($benefitBlock['enabled'] ?? null) && $benefitItems !== []
            ? array_map(static fn (array $item): array => ['image' => JsValue::truthy($item['image'] ?? null) ? ShopImages::path($item['image'], $version) : '', 'title' => $item['title'] ?? null, 'text' => $item['text'] ?? null], $benefitItems)
            : [];
        $brandBlock = self::map($site['brands'] ?? null);
        $brandItems = ShopKnowledge::listOf($brandBlock['items'] ?? null);
        $brands = JsValue::truthy($brandBlock['enabled'] ?? null) && $brandItems !== []
            ? ['title' => JsValue::text($brandBlock['title'] ?? null), 'items' => array_map(static fn (array $item): array => ['image' => ShopImages::path($item['image'] ?? null, $version), 'name' => $item['name'] ?? null], $brandItems)]
            : null;
        $quoteBlock = self::map($site['quote'] ?? null);
        $quoteWords = JsValue::truthy($quoteBlock['enabled'] ?? null) && JsValue::truthy($quoteBlock['text'] ?? null) ? JsValue::words(JsValue::trim(JsValue::string($quoteBlock['text']))) : [];
        if ($quoteWords === [] && JsValue::truthy($quoteBlock['enabled'] ?? null) && JsValue::truthy($quoteBlock['text'] ?? null)) {
            // ''.split(/\s+/) gives one empty word: a quote of only spaces still makes the block.
            $quoteWords = [''];
        }
        $quoteLast = count($quoteWords) > 1 ? (string) array_pop($quoteWords) : '';
        $quote = $quoteWords !== [] || $quoteLast !== '' ? ['head' => implode(' ', $quoteWords), 'last' => $quoteLast] : null;
        $businessBlock = self::map($site['business'] ?? null);
        $withForm = JsValue::truthy($businessBlock['form'] ?? null) && $shop['businessForm'];
        $business = JsValue::truthy($businessBlock['enabled'] ?? null) ? [
            'image' => ShopImages::picture($businessBlock['image'] ?? null, $version),
            'title' => $businessBlock['title'] ?? null,
            'text' => JsValue::text($businessBlock['text'] ?? null),
            'button' => JsValue::text($businessBlock['button'] ?? null),
            'href' => self::linkOf($businessBlock['link'] ?? null, 'registreren/'),
            'form' => $withForm ? ['sent' => $shop['businessSent']] : null,
        ] : null;
        $subItemScript = false;
        foreach ([...$bestsellers, ...$featured] as $product) {
            if (JsValue::truthy($product['subItems'] ?? null)) {
                $subItemScript = true;
                break;
            }
        }

        return [
            ...$base,
            'scripts' => ['subItems' => $subItemScript, 'productCards' => $featured !== []],
            'page' => ['kind' => 'home', 'empty' => false, 'hero' => $heroModel, 'tiles' => $tiles, 'popular' => $popular, 'banners' => $banners, 'columns' => $columns, 'benefits' => $benefits, 'brands' => $brands, 'quote' => $quote, 'business' => $business],
        ];
    }

    /**
     * The company and the website for search engines (organizationJsonLd in seo.js).
     *
     * @param  array<mixed>  $site
     * @return list<array<string, mixed>>
     */
    public static function organizationJsonLd(array $site, string $baseUrl, string $imageUrl): array
    {
        $contact = self::map($site['contact'] ?? null);
        $footer = self::map($site['footer'] ?? null);
        $address = self::splitAddress(JsValue::text($contact['address'] ?? null));
        $id = ShopLayout::absoluteUrl($baseUrl, '#bedrijf');
        $store = ['@context' => 'https://schema.org', '@type' => 'Store', '@id' => $id, 'name' => ShopLayout::SHOP_NAME, 'legalName' => 'AquaTech Service', 'url' => $baseUrl];
        if (JsValue::truthy($footer['about'] ?? null)) {
            $store['description'] = $footer['about'];
        }
        if ($imageUrl !== '') {
            $store['image'] = $imageUrl;
        }
        if (JsValue::truthy($contact['email'] ?? null)) {
            $store['email'] = $contact['email'];
        }
        if (JsValue::truthy($contact['phone'] ?? null)) {
            $store['telephone'] = self::internationalPhone(JsValue::string($contact['phone']));
        }
        if ($address['streetAddress'] !== '') {
            $store['address'] = ['@type' => 'PostalAddress', ...$address, 'addressCountry' => 'NL'];
        }
        if (JsValue::truthy($contact['kvk'] ?? null)) {
            $store['identifier'] = ['@type' => 'PropertyValue', 'propertyID' => 'KvK', 'value' => $contact['kvk']];
        }
        $store['areaServed'] = ['@type' => 'Country', 'name' => 'Nederland'];
        $website = [
            '@context' => 'https://schema.org', '@type' => 'WebSite', '@id' => ShopLayout::absoluteUrl($baseUrl, '#website'), 'name' => ShopLayout::SHOP_NAME, 'url' => $baseUrl, 'inLanguage' => 'nl-NL',
            'publisher' => ['@id' => $id],
            'potentialAction' => ['@type' => 'SearchAction', 'target' => ['@type' => 'EntryPoint', 'urlTemplate' => ShopLayout::absoluteUrl($baseUrl, 'zoeken/?q={search_term_string}')], 'query-input' => 'required name=search_term_string'],
        ];

        return [$store, $website];
    }

    /**
     * The first product with a picture of a main category, preferably in stock (groupShowcase).
     *
     * @param  array<string, mixed>  $group
     * @param  list<array<string, mixed>>  $products
     * @return array<string, mixed>|null
     */
    private static function showcase(array $group, array $products): ?array
    {
        $own = array_values(array_filter($products, static fn (array $product): bool => ($product['groupSlug'] ?? null) === ($group['slug'] ?? null) && JsValue::truthy($product['image'] ?? null)));
        foreach ($own as $product) {
            if (JsValue::truthy($product['inStock'] ?? null)) {
                return $product;
            }
        }

        return $own[0] ?? null;
    }

    /** The full address of the hero image for sharing (homeImage). */
    private static function shareImage(string $baseUrl, mixed $reference, string $version): string
    {
        $source = ShopImages::src('', $reference, $version);

        return $source !== '' ? ShopLayout::absoluteUrl($baseUrl, $source) : '';
    }

    /** The address of a button from Beheer, or the fallback (linkOf). */
    private static function linkOf(mixed $link, string $fallback): string
    {
        return JsValue::truthy($link) ? JsValue::string($link) : $fallback;
    }

    /**
     * Street, postcode and place of an address like "Oenenburgweg 218, 8072 GP Nunspeet" (splitAddress).
     *
     * @return array{streetAddress: string, postalCode?: string, addressLocality?: string}
     */
    private static function splitAddress(string $address): array
    {
        $text = JsValue::trim($address);
        if (preg_match('/^(.*?),\s*(\d{4}\s?[A-Za-z]{2})\s+(.+)$/u', $text, $match) === 1) {
            return ['streetAddress' => JsValue::trim($match[1]), 'postalCode' => JsValue::trim($match[2]), 'addressLocality' => JsValue::trim($match[3])];
        }

        return ['streetAddress' => $text];
    }

    /** The phone number with country code (internationalPhone). */
    private static function internationalPhone(string $phone): string
    {
        $digits = (string) preg_replace('/[^0-9+]/', '', $phone);
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '+')) {
            return $digits;
        }
        if (str_starts_with($digits, '00')) {
            return '+'.substr($digits, 2);
        }

        return str_starts_with($digits, '0') ? '+31'.substr($digits, 1) : $digits;
    }

    /**
     * An object of the content (anything else counts as empty).
     *
     * @return array<string, mixed>
     */
    private static function map(mixed $value): array
    {
        /** @var array<string, mixed> */
        return is_array($value) ? $value : [];
    }
}
