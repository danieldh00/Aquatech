<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\SubItems\SubItemSheetWriter;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/** "Opslaan" under the Subartikelen list: manufacturer numbers, linked and new sub-articles at once (Melding: TAK-0643). */
final class SaveSubItemRowsController
{
    public function __invoke(SubItemRowsRequest $request, Article $article, SubItemSheetWriter $writer, AuditLog $audit, ArticleResponse $response): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $done = $writer->save($article, $request->subItemRows(), $actor->id);
        $audit->record('articles.sub_item_rows_saved', $actor->id, ['group' => $article->code, ...$done]);

        return $response->make($article->refresh());
    }
}
