<?php

namespace App\Domains\Webshop\Content;

/**
 * The start page as a list of blocks (ADR 0177), stored under the key `home`: the blocks in the order the admin chose and
 * the texts for search engines. Until 2026-12 the start page was a fixed row of sections inside the part `site`;
 * fromSite() turns those sections into the same blocks in the same order. The take-over migration uses it once, and the
 * shop uses it while nothing is stored under `home` (a new organisation: the default sections).
 */
final class HomeBlocks
{
    /** Look of a block that is on no page: a section that was switched off keeps its content this way. */
    private const array HIDDEN = ['pc' => false, 'phone' => false];

    /**
     * The start page, cleaned.
     *
     * @param  bool  $draft  Keep what is not finished (BlockSanitizer::draft).
     * @return array{seoTitle: string, description: string, blocks: list<array<string, mixed>>}
     *
     * @throws ContentRefused
     */
    public static function clean(mixed $input, bool $draft = false): array
    {
        $given = is_array($input) ? $input : [];
        $blocks = is_array($given['blocks'] ?? null) ? $given['blocks'] : [];

        return [
            'seoTitle' => ContentSanitizer::seoText($given['seoTitle'] ?? null, 70),
            'description' => ContentSanitizer::text($given['description'] ?? null, 200),
            'blocks' => $draft ? BlockSanitizer::draft($blocks) : BlockSanitizer::blocks($blocks),
        ];
    }

    /**
     * The old sections of the start page as blocks, in the order the shop showed them. The strip with main categories,
     * the planner and the popular products had no settings; they become blocks of their own.
     *
     * @param  array<array-key, mixed>  $site  The part `site` as stored (completed with the defaults here).
     * @return array{seoTitle: string, description: string, blocks: list<array<string, mixed>>}
     */
    public static function fromSite(array $site): array
    {
        $site = ContentSanitizer::site($site);
        $section = static fn (string $name, string $type): array => [
            'type' => $type,
            ...(is_array($site[$name] ?? null) ? $site[$name] : []),
            ...(is_array($site[$name] ?? null) && ($site[$name]['enabled'] ?? null) === false ? ['look' => self::HIDDEN] : []),
        ];

        return self::clean(['blocks' => [
            $section('hero', 'hero'),
            ['type' => 'assortment'],
            ['type' => 'planner'],
            ['type' => 'popular'],
            $section('banners', 'banners'),
            $section('columns', 'product-columns'),
            $section('benefits', 'benefits'),
            $section('brands', 'brands'),
            $section('quote', 'quote'),
            $section('business', 'business'),
        ]]);
    }

    /**
     * The start page the shop shows: what is stored, or the old sections while there is nothing (valid) stored.
     *
     * @param  array<array-key, mixed>  $site
     * @return array{seoTitle: string, description: string, blocks: list<array<string, mixed>>}
     */
    public static function shown(mixed $home, array $site): array
    {
        if (is_array($home)) {
            try {
                return self::clean($home);
            } catch (ContentRefused) {
                // A start page that no longer passes the rules falls back like a page that is left out.
            }
        }

        return self::fromSite($site);
    }
}
