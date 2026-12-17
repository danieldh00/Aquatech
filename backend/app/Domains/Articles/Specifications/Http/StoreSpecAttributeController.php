<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\Specifications\SpecAttribute;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Adds an attribute ("+ Kenmerk"); it is linked to a category separately.
 */
final class StoreSpecAttributeController
{
    public function __invoke(SpecAttributeRequest $request, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $attribute = SpecAttribute::query()->create($request->fields());
        $audit->record('articles.spec_attribute_created', $actor->id, ['attribute' => $attribute->id, 'name' => $attribute->name]);

        return new JsonResponse(SpecAttributeResponse::of($attribute), 201);
    }
}
