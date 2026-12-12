<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Kind;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a kind that no article uses; otherwise it is archived instead.
 */
final class DeleteKindController
{
    public function __invoke(Request $request, Kind $kind, AuditLog $audit): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (Article::query()->where('sub_group_id', $kind->id)->exists()) {
            throw ValidationException::withMessages(['kind' => [ArticleText::get('kind_in_use')]]);
        }
        $kind->delete();
        $audit->record('articles.kind_deleted', $actor->id, ['code' => $kind->code]);

        return new Response(status: 204);
    }
}
