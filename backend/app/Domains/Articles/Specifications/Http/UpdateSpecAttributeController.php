<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\Specifications\SpecAttribute;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Changes name, unit, choices or "Meerdere waarden toegestaan" of an attribute (the request guards values in use).
 */
final class UpdateSpecAttributeController
{
    public function __invoke(SpecAttributeRequest $request, SpecAttribute $specAttribute, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $specAttribute->fill($request->fields())->save();
        $audit->record('articles.spec_attribute_updated', $actor->id, ['attribute' => $specAttribute->id, 'name' => $specAttribute->name]);

        return new JsonResponse(SpecAttributeResponse::of($specAttribute));
    }
}
