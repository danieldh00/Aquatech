<?php

namespace App\Domains\Website;

use App\Domains\Website\Pages\DatabasePages;
use App\Domains\Website\Pages\PageCache;
use App\Domains\Website\Pages\PageContent;
use App\Domains\Website\Settings\WebsiteSettings;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** aquatechservice.nl, shown and managed by the Hub (ADR 0196). */
final class WebsiteServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PageContent::class, DatabasePages::class);
        // Read once per request.
        $this->app->scoped(WebsiteSettings::class);
    }

    public function boot(): void
    {
        // Every change of the content, wherever it comes from.
        Event::listen(['eloquent.saved: '.__NAMESPACE__.'\Models\*', 'eloquent.deleted: '.__NAMESPACE__.'\Models\*'], static function (): void {
            PageCache::clear();
        });
    }
}
