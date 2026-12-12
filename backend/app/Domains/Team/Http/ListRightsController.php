<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\Rights;
use Illuminate\Http\JsonResponse;

/**
 * The catalogue of rights, for the role editor.
 */
final class ListRightsController
{
    public function __invoke(): JsonResponse
    {
        $rights = [];
        foreach (Rights::all() as $key => $info) {
            $rights[] = [
                'key' => $key,
                'label' => $info['label'],
                'description' => $info['description'],
                'kinds' => $info['kinds'],
                'locked' => $info['locked'],
                'needs' => $info['needs'],
            ];
        }

        return new JsonResponse(['data' => $rights, 'kinds' => Rights::KINDS]);
    }
}
