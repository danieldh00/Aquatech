<?php

namespace App\Domains\Dashboard\Http;

use App\Domains\Dashboard\DashboardKpis;
use Illuminate\Http\JsonResponse;

/** Beheer > Modules > KPI's: every KPI with whether it is on and whether its module is on. */
final class ShowKpiSettingsController
{
    public function __invoke(DashboardKpis $kpis): JsonResponse
    {
        return new JsonResponse($kpis->describe(), 200, ['Cache-Control' => 'no-store']);
    }
}
