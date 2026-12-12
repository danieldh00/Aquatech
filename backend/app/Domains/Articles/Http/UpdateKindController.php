<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Kind;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Renames, reorders or archives a kind; code and brand stay.
 */
final class UpdateKindController
{
    public function __invoke(KindRequest $request, Kind $kind, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $kind->forceFill([
            'name' => $request->string('name')->trim()->toString(),
            'sort' => $request->has('sort') ? $request->integer('sort') : $kind->sort,
            'archived_at' => $request->has('archived') ? ($request->boolean('archived') ? ($kind->archived_at ?? now()) : null) : $kind->archived_at,
        ])->save();
        $audit->record('articles.kind_updated', $actor->id, ['code' => $kind->code]);

        return new JsonResponse(['id' => $kind->id]);
    }
}
