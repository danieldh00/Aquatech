<?php

namespace App\Domains\Webshop\Report;

use Illuminate\Http\JsonResponse;

/**
 * GET /api/webshop/report: the sales report of the webshop (right beheer; contains purchase prices).
 */
final class ShowReportController
{
    public function __invoke(ReportRequest $request, SalesReport $report): JsonResponse
    {
        return new JsonResponse($report->build($request->from(), $request->to(), $request->chartInterval()), 200, ['Cache-Control' => 'no-store']);
    }
}
