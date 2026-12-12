<?php

namespace App\Domains\Monitoring\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Monitoring\Monitor;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /api/admin/monitoring/test: a marked test notice through every channel that is set. */
final class TestMonitoringController
{
    public function __invoke(Request $request, Monitor $monitor, AuditLog $audit): JsonResponse
    {
        $result = $monitor->sendTest();
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('bewaking_testmelding', $actor->id, ['mail' => $result['mail']['ok'], 'webhook' => $result['webhook']['ok'], 'heartbeat' => $result['heartbeat']['ok']]);

        return new JsonResponse($result, 200, ['Cache-Control' => 'no-store']);
    }
}
