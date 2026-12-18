<?php

namespace Tests\Feature\Domains\Logboek;

use App\Domains\Logboek\AppLogEntry;
use App\Domains\Orderpick\ShipmentRefused;
use App\Domains\StockCounts\CountConflict;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/** Answers the app gives on purpose (refusals, 401) are not errors in the Logboek; real failures still are. */
final class ExpectedRefusalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('api')->group(static function (): void {
            Route::get('/api/test-refusal', static fn () => throw new ShipmentRefused(409, 'not_pickable', message: 'Niet klaar.'));
            Route::get('/api/test-conflict', static fn () => throw new CountConflict('Niets te tellen.', 'no_items'));
            Route::get('/api/test-provider', static fn () => throw new ShipmentRefused(502, 'label_failed', message: 'Provider stuk.'));
            Route::get('/api/test-crash', static fn () => throw new RuntimeException('Kapot'));
        });
        Route::middleware(['api', 'auth:sanctum'])->get('/api/test-auth', static fn () => 'ok');
    }

    public function test_a_refusal_is_answered_but_not_logged(): void
    {
        $this->getJson('/api/test-refusal')->assertStatus(409)->assertJsonPath('code', 'not_pickable');
        $this->getJson('/api/test-conflict')->assertStatus(409)->assertJsonPath('code', 'no_items');

        $this->assertSame(0, AppLogEntry::query()->where('source', 'fout')->count());
    }

    public function test_a_failing_provider_and_a_crash_are_still_logged(): void
    {
        $this->getJson('/api/test-provider')->assertStatus(502);
        $this->getJson('/api/test-crash')->assertStatus(500);

        $this->assertSame(2, AppLogEntry::query()->where('source', 'fout')->count());
    }

    public function test_unauthenticated_is_a_json_401_even_without_json_headers(): void
    {
        $this->get('/api/test-auth', ['Accept' => 'text/html'])->assertStatus(401)->assertJsonPath('message', 'Unauthenticated.');

        $this->assertSame(0, AppLogEntry::query()->where('source', 'fout')->count());
    }
}
