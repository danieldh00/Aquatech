<?php

namespace App\Domains\Webshop\Content;

/**
 * What the shop shows when nothing is published (ADR 0138), from `resources/webshop/shop-content-defaults.json`,
 * written from the old app by `scripts/omzetting/shop-content-defaults.mjs`: the blocks of the start page, the menu
 * tree, the start text of "Over ons", the legal pages, the picture files of the shop, notice colours and product groups.
 */
final class ContentDefaults
{
    /** The product group for what fits nowhere; it has no head category in the menu. */
    public const string OTHER_GROUP = 'overig';

    /** @var array<array-key, mixed>|null */
    private static ?array $loaded = null;

    /** @return array<array-key, mixed> */
    private static function all(): array
    {
        if (self::$loaded === null) {
            $decoded = json_decode((string) file_get_contents(resource_path('webshop/shop-content-defaults.json')), true, 64, JSON_THROW_ON_ERROR);
            self::$loaded = is_array($decoded) ? $decoded : [];
        }

        return self::$loaded;
    }

    /** @return array<array-key, mixed> */
    private static function section(string $name): array
    {
        $value = self::all()[$name] ?? [];

        return is_array($value) ? $value : [];
    }

    /**
     * The default blocks of the start page, header and footer.
     *
     * @return array<array-key, mixed>
     */
    public static function site(): array
    {
        return self::section('site');
    }

    /**
     * The default menu tree (head categories with `group`).
     *
     * @return list<array<array-key, mixed>>
     */
    public static function menuRoots(): array
    {
        $roots = self::section('menu')['roots'] ?? [];

        return is_array($roots) ? array_values(array_filter($roots, 'is_array')) : [];
    }

    /**
     * A key → name list of the defaults.
     *
     * @return array<string, string>
     */
    private static function names(string $section): array
    {
        $names = [];
        foreach (self::section($section) as $key => $name) {
            if (is_string($name)) {
                $names[(string) $key] = $name;
            }
        }

        return $names;
    }

    public static function aboutBody(): string
    {
        $body = self::all()['aboutBody'] ?? '';

        return is_string($body) ? $body : '';
    }

    /**
     * The template of the place pages (ADR 0178) until the admin publishes an own one; `{plaats}` is the name of the place.
     *
     * @return array<string, mixed>
     */
    public static function placeTemplate(): array
    {
        return [
            'type' => ContentSanitizer::PLACE_TEMPLATE,
            'title' => 'Beregening in {plaats}',
            'seoTitle' => 'Beregening in {plaats}: materiaal en advies',
            'description' => 'Beregening voor je tuin of terrein in {plaats}? Bestel het materiaal online en vraag gerust om advies.',
            'intro' => 'Een groene tuin in {plaats}, ook als het weken droog is.',
            'column' => 'over-ons',
            'blocks' => [
                ['type' => 'text', 'html' => '<p>Met een beregeningsinstallatie krijgt je tuin in {plaats} op vaste tijden precies genoeg water. Je kiest zelf het materiaal, of je vraagt ons om advies over een installatie die past bij je tuin, je waterbron en je beplanting.</p>'],
                ['type' => BlockSanitizer::PLACE_TEXT],
                ['type' => 'columns', 'items' => [
                    ['title' => 'Materiaal', 'text' => 'Sproeiers, leidingen, pompen en besturing uit één webshop.'],
                    ['title' => 'Advies', 'text' => 'We denken mee over de verdeling van sproeiers en de waterdruk.'],
                    ['title' => 'Bezorgd', 'text' => 'Je bestelling komt naar je adres in {plaats}.'],
                ]],
                ['type' => 'cta', 'title' => 'Beregening in {plaats} laten uitzoeken?', 'text' => 'Vertel ons over je tuin, dan denken we met je mee.', 'button' => 'Neem contact op', 'link' => 'contact/'],
            ],
        ];
    }

    /**
     * The picture files the shop serves (`asset:<name>`).
     *
     * @return list<string>
     */
    public static function assets(): array
    {
        return array_values(array_filter(self::section('assets'), 'is_string'));
    }

    public static function isAsset(string $name): bool
    {
        return in_array($name, self::assets(), true);
    }

    /**
     * Notice colour key → name in Beheer.
     *
     * @return array<string, string>
     */
    public static function noticeColors(): array
    {
        return self::names('noticeColors');
    }

    /**
     * Product group slug → name, in the order of the shop (the last is "Overig").
     *
     * @return array<string, string>
     */
    public static function groups(): array
    {
        return self::names('groups');
    }

    /**
     * The legal pages as start text in Beheer, with the contact details of the shop in place of the default ones.
     *
     * @param  array<array-key, mixed>  $contact
     * @return array<array-key, mixed>
     */
    public static function legal(array $contact): array
    {
        $default = self::site()['contact'] ?? [];
        $replace = [];
        foreach (['phone', 'email', 'kvk', 'address'] as $field) {
            $from = is_array($default) ? ($default[$field] ?? null) : null;
            $to = $contact[$field] ?? null;
            if (is_string($from) && $from !== '' && is_string($to) && $to !== '') {
                $replace[self::escape($from)] = self::escape($to);
            }
        }
        $pages = [];
        foreach (self::section('legal') as $slug => $page) {
            if (is_array($page) && is_string($page['body'] ?? null)) {
                $page['body'] = strtr($page['body'], $replace);
            }
            $pages[$slug] = $page;
        }

        return $pages;
    }

    /** Escapes text for HTML like the old app (`&#39;` for a quote). */
    public static function escape(string $text): string
    {
        return strtr($text, ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;', "'" => '&#39;']);
    }
}
