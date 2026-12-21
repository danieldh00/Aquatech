<?php

namespace App\Domains\Monitoring\Health\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Monitoring\Health\HealthToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/admin/health-token: makes a new health API token and replaces the old one at once (Melding: TAK-0314).
 * The answer is the only time the token is shown; only its hash is stored. The audit line never holds the token.
 */
final class CreateHealthTokenController
{
    public function __invoke(Request $request, HealthToken $token, AuditLog $audit): JsonResponse
    {
        $replaced = $token->status()['set'];
        $value = $token->generate();
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('health_api_token', $actor->id, ['vervangen' => $replaced]);

        return new JsonResponse(['token' => $value, ...$token->status()], 201, ['Cache-Control' => 'no-store']);
    }
}
