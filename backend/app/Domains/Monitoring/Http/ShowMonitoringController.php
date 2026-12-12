<?php

namespace App\Domains\Monitoring\Http;

use App\Domains\Mail\MailAccount;
use App\Domains\Monitoring\Monitor;
use App\Domains\Monitoring\MonitoringSettings;
use Illuminate\Http\JsonResponse;

/** GET /api/admin/monitoring: the whole screen Beheer > Systeem > Bewaking. */
final class ShowMonitoringController
{
    public function __invoke(MonitoringSettings $settings, Monitor $monitor, MailAccount $mail): JsonResponse
    {
        return new JsonResponse(MonitoringView::overview($settings, $monitor, $mail), 200, ['Cache-Control' => 'no-store']);
    }
}
