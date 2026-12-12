<?php

namespace App\Domains\Articles\Labels\Http;

use App\Domains\Articles\Labels\LabelTemplates;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/articles/label-templates: saves the label templates (right `beheer`).
 */
final class UpdateLabelTemplatesController
{
    public function __invoke(UpdateLabelTemplatesRequest $request, LabelTemplates $templates, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        // A new template has no key yet, so the default can also come as its position in the list.
        $templates->save([...$request->only(['templates', 'default_key']), 'defaultIndex' => $request->input('default_index') === null ? -1 : $request->integer('default_index')]);
        $audit->record('articles.label_templates_updated', $actor->id, ['templates' => count($request->array('templates'))]);

        return new JsonResponse($templates->config());
    }
}
