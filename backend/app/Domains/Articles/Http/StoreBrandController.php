<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Brand;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Adds a brand.
 */
final class StoreBrandController
{
    public function __invoke(BrandRequest $request, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $brand = Brand::query()->create([
            'code' => $request->code(),
            'name' => $request->string('name')->trim()->toString(),
            'sort' => $request->integer('sort'),
        ]);
        $audit->record('articles.brand_created', $actor->id, ['code' => $brand->code]);

        return new JsonResponse(['id' => $brand->id], 201);
    }
}
