<?php

namespace App\Domains\Monitoring\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Mail\MailAccount;
use App\Domains\Monitoring\Monitor;
use App\Domains\Monitoring\MonitoringSettings;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/admin/monitoring/config: stores the settings. The audit holds what changed, never the addresses themselves
 * (a webhook or heartbeat address often carries a token).
 */
final class UpdateMonitoringController
{
    public function __invoke(UpdateMonitoringRequest $request, MonitoringSettings $settings, Monitor $monitor, MailAccount $mail, AuditLog $audit): JsonResponse
    {
        $next = $settings->save($request->config());
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('bewaking_instellingen', $actor->id, [
            'aan' => $next['enabled'], 'ontvangers' => count($next['recipients']), 'webhook' => $next['webhook_url'] !== '',
            'heartbeat' => $next['heartbeat_url'] !== '', 'gedempt' => implode(',', $next['muted']),
        ]);

        return new JsonResponse(MonitoringView::overview($settings, $monitor, $mail), 200, ['Cache-Control' => 'no-store']);
    }
}
