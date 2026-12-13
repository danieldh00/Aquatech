<?php

namespace App\Domains\Dashboard\Http;

use App\Domains\Dashboard\OpenTasks;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The open tasks of the signed-in user, for the dashboard block and the bell. */
final class ShowOpenTasksController
{
    public function __invoke(Request $request, OpenTasks $tasks): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return new JsonResponse(['tasks' => $tasks->for($user)], 200, ['Cache-Control' => 'no-store']);
    }
}
