<?php

namespace App\Domains\Planner\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Planner\SprinklerLibrary;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Back to the standard sprinkler library: removes every own row.
 */
final class ResetSprinklerLibraryController
{
    public function __invoke(Request $request, SprinklerLibrary $library, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $removed = $library->reset();
        if ($removed > 0) {
            $audit->record('sproeierbibliotheek_standaard', $user->id, ['removed' => $removed]);
        }

        return new JsonResponse(['own' => null, 'updatedAt' => null, 'removed' => $removed]);
    }
}
