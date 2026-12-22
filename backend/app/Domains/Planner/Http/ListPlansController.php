<?php

namespace App\Domains\Planner\Http;

use App\Domains\Planner\PlanView;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The own plans ("Mijn plannen"), with `all=1` and the right plannen.alle every plan of the organisation (Plannenoverzicht).
 * Filters: `review` (status), `archief` (verberg, alleen, alles), `deleted=1` (only for beheer). A beheerder also gets
 * the number of steps in the timeline.
 */
final class ListPlansController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $admin = $user->hasRight('plannen.volledig') && $user->hasRight('plannen.alle');
        $review = $request->query('review');
        $archive = $request->query('archief');

        $list = PlanView::list(
            $user,
            all: $request->query('all') === '1' && $user->hasRight('plannen.alle'),
            review: is_string($review) ? $review : null,
            archive: is_string($archive) ? $archive : PlanView::ARCHIVE_HIDE,
            withDeleted: $request->query('deleted') === '1',
            admin: $admin,
        );

        return new JsonResponse($list, 200, ['Cache-Control' => 'no-store']);
    }
}
