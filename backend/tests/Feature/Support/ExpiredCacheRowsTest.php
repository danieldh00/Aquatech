<?php

namespace Tests\Feature\Support;

use App\Support\Database\ExpiredCacheRows;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Expired rows of the database cache do not stay for good and in every backup (Melding: TAK-0527). */
final class ExpiredCacheRowsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_expired_rows_are_removed(): void
    {
        $store = Cache::store('database');
        $store->put('rapport', 'gegevens van een klant', 900);
        $store->put('antwoord', 'nog geldig', 86400 * 10);
        $store->forever('vast', 'blijft');
        $this->travel(3)->days();

        $this->assertSame(1, app(ExpiredCacheRows::class)->prune());
        $this->assertSame(2, DB::table('cache')->count());
        $this->assertSame('nog geldig', $store->get('antwoord'));
        $this->assertSame('blijft', $store->get('vast'));
    }

    public function test_it_runs_every_hour(): void
    {
        $names = array_map(static fn ($event): ?string => $event->description, app(Schedule::class)->events());
        $this->assertContains('cacheregels-opruimen', $names);
    }
}
