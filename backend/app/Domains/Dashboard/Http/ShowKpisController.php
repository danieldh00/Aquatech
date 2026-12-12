<?php

namespace App\Domains\Dashboard\Http;

use App\Domains\Dashboard\DashboardKpis;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The KPIs of the dashboard: only what the setting, the modules and the rights of this user allow. */
final class ShowKpisController
{
    public function __invoke(Request $request, DashboardKpis $kpis): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return new JsonResponse(['kpis' => $kpis->for($user)], 200, ['Cache-Control' => 'no-store']);
    }
}
