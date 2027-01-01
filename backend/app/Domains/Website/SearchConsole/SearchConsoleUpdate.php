<?php

namespace App\Domains\Website\SearchConsole;

use App\Domains\Website\Pages\PageContent;
use App\Domains\Website\Pages\SitemapController;
use App\Domains\Website\WebsiteAddress;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\Cache;

/** Every fifteen minutes: submits a changed sitemap to Google and asks which pages are in the index. Mostly there is nothing to do. */
final readonly class SearchConsoleUpdate
{
    private const string SITEMAP = SitemapController::ORIGIN.'/sitemap.xml';

    public function __construct(private SearchConsoleApi $google, private PageContent $content, private SearchFigures $figures, private IndexStatus $index, private Tenancy $tenancy) {}

    public function run(): void
    {
        // A copy of the website on another server has the same key.
        if (! WebsiteAddress::isLive() || $this->google->site() === '') {
            return;
        }
        // Google reads a known sitemap again by itself, so only when pages came or went.
        $kept = "search-console.sitemap.{$this->tenancy->id()}";
        $version = hash('xxh128', $this->google->site()."\n".implode("\n", $this->content->sitemapPaths()));
        try {
            if (Cache::get($kept) !== $version) {
                $this->google->submit(self::SITEMAP);
                Cache::forever($kept, $version);
                $this->figures->forget();
            }
        } catch (SearchConsoleFailed) {
            // SearchConsoleApi wrote down why; the next round tries again.
        }
        try {
            // Every round has at least one answer or fails, so this ends.
            while ($this->index->next() > 0);
        } catch (SearchConsoleFailed) {
            // The same.
        }
    }
}
