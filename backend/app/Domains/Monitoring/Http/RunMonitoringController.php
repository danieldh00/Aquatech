<?php

namespace App\Domains\Monitoring\Http;

use App\Domains\Mail\MailAccount;
use App\Domains\Monitoring\Monitor;
use App\Domains\Monitoring\MonitoringSettings;
use Illuminate\Http\JsonResponse;

/** POST /api/admin/monitoring/run: "Nu controleren", every check at once (also during the start grace). */
final class RunMonitoringController
{
    public function __invoke(MonitoringSettings $settings, Monitor $monitor, MailAccount $mail): JsonResponse
    {
        $summary = $monitor->runRound(force: true);

        return new JsonResponse(['ran' => $summary['ran'], 'busy' => $summary['busy'] ?? false, ...MonitoringView::overview($settings, $monitor, $mail)], 200, ['Cache-Control' => 'no-store']);
    }
}
