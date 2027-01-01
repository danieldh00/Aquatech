<?php

namespace App\Domains\Website;

use App\Domains\Website\Models\PageLayout;
use App\Domains\Website\Pages\DatabasePages;
use App\Domains\Website\Pages\PageCache;
use App\Domains\Website\Pages\PageContent;
use App\Domains\Website\Settings\WebsiteSettings;
use App\Domains\Website\Transfer\WebsiteImport;
use Illuminate\Database\Eloquent\Model;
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
        Event::listen(['eloquent.saved: '.__NAMESPACE__.'\Models\*', 'eloquent.deleted: '.__NAMESPACE__.'\Models\*'], static function (string $event, array $models): void {
            $model = $models[0] ?? null;
            // From now on the Hub has content the old website does not have.
            if (! $model instanceof Model || str_contains($event, 'deleted') || $model->wasRecentlyCreated || $model->wasChanged()) {
                WebsiteImport::lock();
            }
            // A draft of the page builder is saved every few seconds and no visitor sees it. Layouts clears the cache when they get something else.
            if (! $model instanceof PageLayout) {
                PageCache::clear();
            }
        });
    }
}
