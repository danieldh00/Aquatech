<?php

namespace Tests\Feature\Fundament;

use Tests\TestCase;

/**
 * CORS (Melding: TAK-0189): only the AI connection (MCP and its OAuth endpoints, bearer tokens) answers other origins;
 * every other /api address gives a browser on another site no CORS headers, so it cannot read the answer.
 */
final class CorsTest extends TestCase
{
    private const array PREFLIGHT = ['Origin' => 'https://evil.example', 'Access-Control-Request-Method' => 'GET'];

    public function test_the_app_api_does_not_answer_other_origins(): void
    {
        $this->withHeaders(self::PREFLIGHT)->options('/api/me')->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->withHeaders(['Origin' => 'https://evil.example'])->getJson('/api/me')->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->withHeaders(self::PREFLIGHT)->options('/sanctum/csrf-cookie')->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_the_ai_connection_answers_other_origins_without_credentials(): void
    {
        $this->withHeaders([...self::PREFLIGHT, 'Access-Control-Request-Method' => 'POST'])->options('/api/mcp')
            ->assertHeader('Access-Control-Allow-Origin', '*')->assertHeaderMissing('Access-Control-Allow-Credentials');
        $this->withHeaders(self::PREFLIGHT)->options('/api/oauth/token')->assertHeader('Access-Control-Allow-Origin', '*');
    }
}
