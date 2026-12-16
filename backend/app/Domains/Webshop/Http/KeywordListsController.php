<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\KeywordLists;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Keyword lists in the description for search engines (TAK-0039): `GET /api/webshop/keyword-lists` previews what would
 * move to Zoekwoorden, `POST /api/webshop/keyword-lists` moves the chosen articles (`ids`, at most KeywordLists::LIMIT).
 */
final class KeywordListsController
{
    public function preview(KeywordLists $lists): JsonResponse
    {
        return new JsonResponse($lists->preview(), 200, ['Cache-Control' => 'no-store']);
    }

    public function apply(Request $request, KeywordLists $lists): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:'.KeywordLists::LIMIT], 'ids.*' => ['required', 'uuid']]);
        /** @var User $actor */
        $actor = $request->user();
        /** @var list<string> $ids */
        $ids = [];
        foreach ((array) $data['ids'] as $id) {
            $ids[] = is_string($id) ? $id : '';
        }

        return new JsonResponse(['changed' => $lists->apply($ids, $actor->id)]);
    }
}
