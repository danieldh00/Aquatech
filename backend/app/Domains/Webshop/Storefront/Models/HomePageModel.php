<?php

namespace App\Domains\Webshop\Storefront\Models;

/**
 * The view model of the shop home page (Melding: TAK-0183): a port of hub/backend/src/webshop/storefront-vue-home-model.js
 * with the company data for search engines (organizationJsonLd in seo.js). The blocks come from Beheer (ADR 0177).
 *
 * @phpstan-import-type Flags from ShopPageState
 * @phpstan-import-type Content from ShopPublicContent
 */
final class HomePageModel
{
    /** The texts for search engines while Beheer has none for the start page. */
    public const string TITLE = ShopLayout::SHOP_NAME.' – alles voor uw tuinberegening';

    public const string DESCRIPTION = 'Sproeiers, druppelslang, leidingen en pompen voor tuinberegening van AquaTech Service.';

    /**
     * The model: the blocks of the start page in the order of Beheer (BlockModels). While the shop has no products only
     * the big headings show, with a message; the page editor always gets every block.
     *
     * @param  array{content: Content, shop: Flags, catalogue: array<string, mixed>, plannerOn: bool, version: string, today: string, editing?: bool}  $input  The page inputs.
     * @return array<string, mixed>
     */
    public static function of(array $input): array
    {
        $home = $input['content']['home'];
        $shop = $input['shop'];
        $catalogue = $input['catalogue'];
        $version = $input['version'];
        $editing = $input['editing'] ?? false;
        $blocks = BlockModels::visible($home['blocks'], $editing);
        $empty = ! $editing && ShopKnowledge::listOf($catalogue['products'] ?? null) === [];
        if ($empty) {
            $blocks = array_values(array_filter($blocks, static fn (array $block): bool => ($block['type'] ?? null) === 'hero'));
        }
        [$models] = BlockModels::withTitle(BlockModels::of($blocks, $input), false);
        $cards = BlockModels::cards($models);
        $heroImage = null;
        foreach ($blocks as $block) {
            if (($block['type'] ?? null) === 'hero') {
                $heroImage = $block['image'] ?? null;
                break;
            }
        }
        $shareImage = $shop['baseUrl'] !== '' ? self::shareImage($shop['baseUrl'], $heroImage, $version) : '';
        $faq = ShopKnowledge::faqJsonLd(ShopKnowledge::faqEntriesOfPage([], $blocks));

        return [
            'layout' => ShopLayout::layout($input['content'], $shop, ShopKnowledge::listOf($catalogue['groups'] ?? null), $input['plannerOn'], $version, $input['today']),
            'head' => [...ShopLayout::head($shop, [
                'title' => $home['seoTitle'] !== '' ? $home['seoTitle'] : self::TITLE,
                'description' => $home['description'] !== '' ? $home['description'] : self::DESCRIPTION,
                'canonicalPath' => '', 'ogImage' => $shareImage, 'ogType' => 'website',
                'jsonLd' => $shop['baseUrl'] !== '' ? [...self::organizationJsonLd($input['content']['site'], $shop['baseUrl'], $shareImage), ...($faq !== null ? [$faq] : [])] : [],
            ], $version), 'events' => ''],
            'canonical' => true,
            'root' => '',
            'scripts' => ['subItems' => $cards['subItems'], 'productCards' => $cards['cards']],
            'page' => ['kind' => 'home', 'empty' => $empty, 'blocks' => $models],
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

    /** The full address of the hero image for sharing (homeImage). */
    private static function shareImage(string $baseUrl, mixed $reference, string $version): string
    {
        $source = ShopImages::src('', $reference, $version);

        return $source !== '' ? ShopLayout::absoluteUrl($baseUrl, $source) : '';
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
