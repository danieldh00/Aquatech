<?php

namespace Tests\Feature\Domains\Status;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class StatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_returns_only_ok_without_version_or_commit(): void
    {
        config(['app.version' => '0.0.0-337093668e3a']);

        $this->getJson('/api/status')
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);
    }

    public function test_unknown_api_route_returns_json_404(): void
    {
        $this->getJson('/api/does-not-exist')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }

    public function test_the_release_is_only_for_signed_in_users(): void
    {
        $this->getJson('/api/release')->assertUnauthorized();

        $this->actingAs(User::factory()->create())->getJson('/api/release')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonStructure(['version'])->assertJsonCount(1);
    }

    public function test_the_old_public_health_answer_is_gone(): void
    {
        $answer = $this->get('/api/health')->assertUnauthorized();

        $this->assertSame('', $answer->getContent());
    }
}
