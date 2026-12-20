<?php

namespace Tests\Feature\Domains\Status;

use Tests\TestCase;

final class StatusTest extends TestCase
{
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
}
