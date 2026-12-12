<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Brand;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Renames, reorders or archives a brand; the code stays.
 */
final class UpdateBrandController
{
    public function __invoke(BrandRequest $request, Brand $brand, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $brand->forceFill([
            'name' => $request->string('name')->trim()->toString(),
            'sort' => $request->has('sort') ? $request->integer('sort') : $brand->sort,
            'archived_at' => $request->has('archived') ? ($request->boolean('archived') ? ($brand->archived_at ?? now()) : null) : $brand->archived_at,
        ])->save();
        $audit->record('articles.brand_updated', $actor->id, ['code' => $brand->code]);

        return new JsonResponse(['id' => $brand->id]);
    }
}
