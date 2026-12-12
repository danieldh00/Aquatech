<?php

namespace App\Domains\Planner\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Planner\SprinklerLibrary;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Replaces the own sprinkler rows with an uploaded library `{ bodies, nozzles }` (the Excel is read in the browser).
 * Everything is checked again by the planner core; rows equal to the standard are not stored.
 */
final class UpdateSprinklerLibraryController
{
    public function __invoke(Request $request, SprinklerLibrary $library, AuditLog $audit): JsonResponse
    {
        $request->validate(['bodies' => ['present', 'array', 'max:500'], 'nozzles' => ['present', 'array', 'max:2000']]);
        /** @var User $user */
        $user = $request->user();
        $result = $library->replace(['bodies' => $request->input('bodies'), 'nozzles' => $request->input('nozzles')], $user->id);
        if (isset($result['error'])) {
            return new JsonResponse(['message' => $result['error'], 'code' => 'invalid'], 422);
        }
        $counts = $result['counts'] ?? [];
        $problems = $result['problems'] ?? [];
        $audit->record('sproeierbibliotheek_ingelezen', $user->id, ['bodies' => $counts['bodies'] ?? 0, 'nozzles' => $counts['nozzles'] ?? 0, 'skipped' => count($problems)]);

        return new JsonResponse([...$library->get(), 'counts' => $counts, 'problems' => $problems]);
    }
}
