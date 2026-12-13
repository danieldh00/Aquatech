<?php

namespace App\Domains\Dashboard\Http;

use App\Domains\Dashboard\GlobalSearch;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The search box of the sidebar: GET /api/search?q= (signed in, limited per user). */
final class SearchController
{
    public function __invoke(Request $request, GlobalSearch $search): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return new JsonResponse($search->search($user, (string) $request->query('q', '')), 200, ['Cache-Control' => 'no-store']);
    }
}
