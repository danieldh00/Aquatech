<?php

namespace Tests\Feature\Domains\Logboek;

use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * Debug mode (setting debugMode): only a user with `beheer`, only while it is on, only on an error answer that came
 * from an exception; the details never hold secrets or e-mail addresses.
 */
final class DebugModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware(['api', 'auth:sanctum'])->get('/api/test-debug-fout', static function (): never {
            throw new RuntimeException('Kapot bij jan@example.nl met sleutel sk-ant-api03-abcdefghijklmnopqrstuvwxyz0123456789');
        });
    }

    public function test_off_by_default_no_details(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $response = $this->getJson('/api/test-debug-fout')->assertStatus(500)->assertJsonMissingPath('debug');
        $this->assertFalse($response->headers->has('X-Aquatech-Debug'));
    }

    public function test_on_gives_beheer_the_cleaned_details(): void
    {
        app(Settings::class)->set('debugMode', true);
        $this->actingAs(User::factory()->admin()->create());

        $response = $this->getJson('/api/test-debug-fout')->assertStatus(500)
            ->assertHeader('X-Aquatech-Debug', '1')
            ->assertJsonPath('debug.databaseCode', null);
        $cause = $response->json('debug.cause');
        $this->assertIsString($cause);
        $this->assertStringStartsWith('RuntimeException: Kapot bij', $cause);
        $this->assertStringNotContainsString('jan@example.nl', $cause);
        $this->assertStringNotContainsString('abcdefghijklmnopqrstuvwxyz', $cause);
        $place = $response->json('debug.place');
        $this->assertIsString($place);
        $this->assertStringStartsWith('tests/Feature/Domains/Logboek/DebugModeTest.php:', $place);
        $this->assertStringNotContainsString('vendor/', json_encode($response->json('debug.trace'), JSON_THROW_ON_ERROR));
    }

    public function test_on_but_without_beheer_no_details(): void
    {
        app(Settings::class)->set('debugMode', true);
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->getJson('/api/test-debug-fout')->assertStatus(500)->assertJsonMissingPath('debug');
    }

    public function test_a_refusal_without_exception_stays_as_it_is(): void
    {
        app(Settings::class)->set('debugMode', true);
        $this->getJson('/api/me')->assertUnauthorized()->assertJsonMissingPath('debug');
    }
}
