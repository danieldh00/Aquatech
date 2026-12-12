<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Kind;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Adds a kind, under a brand or without one.
 */
final class StoreKindController
{
    public function __invoke(KindRequest $request, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $kind = new Kind;
        $kind->forceFill([
            'code' => $request->code(),
            'main_group_id' => $request->brandId(),
            'name' => $request->string('name')->trim()->toString(),
            'sort' => $request->integer('sort'),
        ])->save();
        $audit->record('articles.kind_created', $actor->id, ['code' => $kind->code]);

        return new JsonResponse(['id' => $kind->id], 201);
    }
}
