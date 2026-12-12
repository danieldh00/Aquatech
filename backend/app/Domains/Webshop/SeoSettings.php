<?php

namespace App\Domains\Webshop;

use App\Domains\Settings\Settings;

/**
 * Findability of the shop for search engines (setting `shopSeo`, ADR 0123). As long as `indexing` is not switched on
 * on purpose, the shop stays closed: noindex on every page, robots.txt blocks everything, no sitemap or feeds. The
 * shop also needs a web address before it opens; it never shows other text to bots than to visitors.
 */
final class SeoSettings
{
    public const string KEY = 'shopSeo';

    public function __construct(private readonly Settings $settings) {}

    /** Whether search engines may index the shop (off by default). */
    public function indexing(): bool
    {
        return ($this->settings->array(self::KEY)['indexing'] ?? false) === true;
    }

    /** Switches indexing on or off. */
    public function save(bool $indexing): void
    {
        $this->settings->set(self::KEY, ['indexing' => $indexing]);
    }
}
