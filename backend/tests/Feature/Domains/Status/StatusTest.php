<?php

namespace Tests\Feature\Domains\Status;

use Tests\TestCase;

final class StatusTest extends TestCase
{
    public function test_status_returns_ok_and_version(): void
    {
        config(['app.version' => '1.2.3']);

        $this->getJson('/api/status')
            ->assertOk()
            ->assertExactJson(['status' => 'ok', 'version' => '1.2.3']);
    }

    public function test_unknown_api_route_returns_json_404(): void
    {
        $this->getJson('/api/does-not-exist')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }
}
