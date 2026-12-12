<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes an article that nothing refers to. Old numbers, supplier links and packagings go with it. A group with
 * sub-articles, or an article that another domain refers to (foreign key), stays: archive it instead.
 */
final class DeleteArticleController
{
    /** PostgreSQL: foreign key violation. */
    private const string FOREIGN_KEY_VIOLATION = '23503';

    public function __invoke(Request $request, Article $article, AuditLog $audit): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (Article::query()->where('group_id', $article->id)->exists()) {
            throw ValidationException::withMessages(['article' => [ArticleText::get('has_sub_items')]]);
        }
        try {
            // Inside a transaction so a foreign key violation rolls back cleanly and surfaces as QueryException.
            DB::transaction(fn () => $article->delete());
        } catch (QueryException $error) {
            if ($error->getCode() === self::FOREIGN_KEY_VIOLATION) {
                throw ValidationException::withMessages(['article' => [ArticleText::get('in_use')]]);
            }
            throw $error;
        }
        $audit->record('articles.deleted', $actor->id, ['article' => $article->code]);

        return new Response(status: 204);
    }
}
