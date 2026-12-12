<?php

namespace Tests\Feature\Domains\Settings;

use App\Domains\Audit\AuditEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_gets_401_and_user_without_beheer_403(): void
    {
        $this->getJson('/api/admin/theme')->assertUnauthorized();
        $this->putJson('/api/admin/theme', ['navy' => '#000000'])->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/admin/theme')->assertForbidden();
        $this->putJson('/api/admin/theme', ['navy' => '#000000'])->assertForbidden();
    }

    public function test_unknown_path_gives_404(): void
    {
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/theme/navy')->assertNotFound();
    }

    public function test_default_theme(): void
    {
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/theme')
            ->assertOk()
            ->assertExactJson([
                'data' => ['navy' => '#172f5e', 'green' => '#137a41', 'teal' => '#2cb0c0'],
                'defaults' => ['navy' => '#172f5e', 'green' => '#137a41', 'teal' => '#2cb0c0'],
                'minimum_contrast' => ['navy' => 4.5, 'green' => 4.5, 'teal' => 0.0],
            ]);
    }

    public function test_update_rejects_unreadable_colours_with_422(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson('/api/admin/theme', ['navy' => 'blauw'])->assertUnprocessable()->assertJsonValidationErrors('navy');
        $this->putJson('/api/admin/theme', ['navy' => '#ffff00'])->assertUnprocessable()->assertJsonValidationErrors('navy');
        $this->putJson('/api/admin/theme', ['green' => '#7fd99f'])->assertUnprocessable()->assertJsonValidationErrors('green');
        $this->putJson('/api/admin/theme', ['teal' => ['x']])->assertUnprocessable()->assertJsonValidationErrors('teal');

        $this->assertSame(0, DB::table('settings')->count());
    }

    public function test_update_stores_only_what_differs_and_the_stylesheet_follows(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->putJson('/api/admin/theme', ['navy' => '0A2240', 'green' => '#137a41', 'teal' => '#fe0'])
            ->assertOk()
            ->assertJsonPath('data', ['navy' => '#0a2240', 'green' => '#137a41', 'teal' => '#ffee00']);

        $stored = DB::table('settings')->where('key', 'theme')->value('value');
        $this->assertIsString($stored);
        $this->assertSame(['navy' => '#0a2240', 'teal' => '#ffee00'], json_decode($stored, true));
        $this->assertTrue(AuditEntry::query()->where('event', 'theme.updated')->where('context->navy', '#0a2240')->exists());

        $css = (string) $this->get('/api/theme.css')->assertOk()->getContent();
        $this->assertStringContainsString('--at-navy: #0a2240;', $css);
        $this->assertStringContainsString('--at-teal: #ffee00;', $css);

        // Back to the defaults: nothing stored and an empty stylesheet.
        $this->putJson('/api/admin/theme', ['navy' => null, 'teal' => ''])->assertOk()->assertJsonPath('data.navy', '#172f5e');
        $this->assertSame(0, DB::table('settings')->count());
        $this->assertSame('', $this->get('/api/theme.css')->getContent());
    }

    public function test_stylesheet_is_public_and_revalidates_with_an_etag(): void
    {
        $response = $this->get('/api/theme.css')->assertOk();

        $this->assertStringStartsWith('text/css', (string) $response->headers->get('Content-Type'));
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-cache', $cacheControl);
        $etag = $response->headers->get('ETag');
        $this->assertIsString($etag);

        $this->withHeaders(['If-None-Match' => $etag])->get('/api/theme.css')->assertStatus(304);
    }

    public function test_stylesheet_also_reaches_a_beheerder_without_2fa(): void
    {
        $this->actingAs(User::factory()->withRole('beheerder')->create())->get('/api/theme.css')->assertOk();
    }
}
