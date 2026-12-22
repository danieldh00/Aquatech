<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\WorkOrders\Timesheet;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * The timesheet (urenstaat): GET /api/worklog gives the period as JSON, GET /api/worklog.xlsx as Excel. With the right
 * `planning` the lines of everyone (or one employee), otherwise only the own lines.
 */
final class TimesheetController
{
    public function __construct(private readonly Timesheet $timesheet, private readonly AuditLog $audit) {}

    /**
     * GET /api/worklog.
     */
    public function show(PeriodRequest $request): JsonResponse
    {
        [$from, $to, $userId] = self::period($request);
        $result = $this->timesheet->build($from, $to, $userId);

        return new JsonResponse([
            'from' => $from, 'to' => $to, 'hours' => $result['hours'], 'hour_lines' => $result['hour_lines'],
            'material_lines' => $result['material_lines'], 'truncated' => $result['truncated'],
            'sheets' => $result['sheets'],
        ]);
    }

    /**
     * GET /api/worklog.xlsx.
     */
    public function export(PeriodRequest $request): Response
    {
        [$from, $to, $userId] = self::period($request);
        /** @var User $user */
        $user = $request->user();
        $this->audit->record('urenstaat_export', $user->id, ['van' => $from, 'tot' => $to]);

        return new Response($this->timesheet->workbook($from, $to, $userId), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="urenstaat-'.$from.'-'.$to.'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * The period and whose lines: without `planning` always the own lines.
     *
     * @return array{0: string, 1: string, 2: string|null}
     */
    private static function period(PeriodRequest $request): array
    {
        /** @var User $user */
        $user = $request->user();
        $asked = $request->input('user_id');
        $userId = $user->hasRight('planning.inzien') ? (is_string($asked) && $asked !== '' ? $asked : null) : $user->id;

        return [$request->string('from')->toString(), $request->string('to')->toString(), $userId];
    }
}
