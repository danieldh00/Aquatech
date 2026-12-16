<?php

namespace App\Domains\Articles\Media\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sets the same picture on several articles (bulk edit, Melding: TAK-0051). An article has one picture, so an existing
 * one is replaced. An unknown id is reported back, not an error for the rest.
 */
final class BulkImageController
{
    public function __invoke(BulkImageRequest $request, ArticleMedia $media, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $picture = $request->picture();
        if ($picture === null) {
            throw ValidationException::withMessages(['image' => [ArticleText::get('upload_missing')]]);
        }
        $thumb = $request->thumbBytes();

        $done = 0;
        $found = Article::query()->select(['id', 'code'])->whereIn('id', $request->ids())->get();
        $unknown = count($request->ids()) - $found->count();
        // All or nothing: a refused picture leaves no article half done.
        DB::transaction(function () use ($found, $media, $picture, $thumb, &$done): void {
            foreach ($found as $article) {
                $problem = $media->setImage($article, $picture['bytes'], $picture['name'], $thumb);
                if ($problem !== null) {
                    throw ValidationException::withMessages(['image' => [ArticleText::get($problem)]]);
                }
                $done++;
            }
        });
        $audit->record('articles.image_bulk', $actor->id, ['done' => $done]);

        return new JsonResponse(['done' => $done, 'unknown' => $unknown]);
    }
}
