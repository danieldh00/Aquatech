<?php

namespace Tests\Concerns;

use App\Domains\Website\Pages\PageCache;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

/**
 * The website aquatechservice.nl with its public content (tests/Fixtures/website, the names in the reviews are made up) on the host of
 * the tests: a path without a host is a page of the website. WEBSITE_HOSTS in phpunit.xml has the names.
 */
trait WithWebsite
{
    protected function setUpWithWebsite(): void
    {
        $tenant = app(Tenancy::class)->id();
        foreach (['pages', 'services', 'projects', 'project_photos', 'steps', 'reviews'] as $table) {
            /** @var list<array<string, mixed>> $rows */
            $rows = json_decode((string) file_get_contents(base_path("tests/Fixtures/website/{$table}.json")), true, flags: JSON_THROW_ON_ERROR);
            foreach ($rows as $row) {
                DB::table("site_{$table}")->insert([...$row, 'tenant_id' => $tenant, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        // The tests run without a build of the frontend.
        $this->withoutVite();
        config(['inertia.ssr.enabled' => false, 'inertia.pages.paths' => [base_path('../frontend/src/website/pages')], 'inertia.pages.extensions' => ['vue']]);
        PageCache::store()->clear();
    }

    /** @param  string  $uri */
    protected function prepareUrlForRequest($uri): string
    {
        return str_starts_with($uri, 'http') ? rtrim($uri, '/') : rtrim('http://website.test/'.ltrim($uri, '/'), '/');
    }
}
