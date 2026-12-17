<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\Specifications\SpecAttribute;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Removes an attribute with its place in every category and the values of the articles (the screen asks first).
 */
final class DeleteSpecAttributeController
{
    public function __invoke(Request $request, SpecAttribute $specAttribute, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $specAttribute->delete();
        $audit->record('articles.spec_attribute_deleted', $actor->id, ['attribute' => $specAttribute->id, 'name' => $specAttribute->name]);

        return new JsonResponse(null, 204);
    }
}
