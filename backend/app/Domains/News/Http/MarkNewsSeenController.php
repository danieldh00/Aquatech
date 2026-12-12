<?php

namespace App\Domains\News\Http;

use App\Domains\News\LastSeen;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The page has been read: everything up to now counts as seen. No audit entry, it changes nothing of the organisation.
 */
final class MarkNewsSeenController
{
    public function __invoke(Request $request, LastSeen $lastSeen): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $lastSeen->markNow($user);

        return new JsonResponse(['unread' => 0]);
    }
}
