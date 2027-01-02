<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Transfer\ArticleImport;
use App\Domains\Articles\Transfer\ArticleImportPlan;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Checks an Excel file with articles, or writes it. Both steps take the same file, so the server keeps nothing in
 * between and the file that was checked is the file that is written (it is checked again).
 */
final class ImportArticlesController
{
    /** One request takes about this long; the web server stops at 60 seconds. The screen sends the same file again for the rest. */
    private const float SECONDS = 30.0;

    /** Writing gets at least this long, also after a slow check. */
    private const float LEAST_SECONDS = 5.0;

    public function __invoke(ImportArticlesRequest $request, ArticleImport $import, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $start = microtime(true);
        // Thousands of rows: more than the 30 seconds of PHP itself. Without a limit (the command line, tests) none is set.
        if ((int) ini_get('max_execution_time') > 0) {
            set_time_limit(60);
        }

        try {
            $plan = $import->plan($request->bytes(), $actor, $request->from());
        } catch (SpreadsheetException $exception) {
            throw ValidationException::withMessages(['file' => [$exception->getMessage()]]);
        }

        if (! $request->applying()) {
            return new JsonResponse($plan->preview($actor));
        }

        $counts = $plan->counts();
        // Only before anything is saved: a later part says which rows it could not save (`failed`) and goes on with the rest.
        $first = $request->from() === 0;
        if ($first && $counts[ArticleImportPlan::WRONG] > 0 && ! $request->skippingErrors()) {
            return new JsonResponse(['message' => ArticleText::get('import_has_errors'), 'code' => 'has_errors', ...$plan->preview($actor)], 409);
        }

        $done = $import->apply($plan, $actor->id, max(self::LEAST_SECONDS, self::SECONDS - (microtime(true) - $start)), tellWrong: ! $first && ! $request->skippingErrors());
        $audit->record('articles.imported', $actor->id, [
            'created' => $done['created'], 'updated' => $done['updated'], 'skipped' => $done['skipped'], 'failed' => count($done['failed']),
        ]);

        return new JsonResponse($done);
    }
}
