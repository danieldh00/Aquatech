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
    public function __invoke(ImportArticlesRequest $request, ArticleImport $import, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $plan = $import->plan($request->bytes(), $actor);
        } catch (SpreadsheetException $exception) {
            throw ValidationException::withMessages(['file' => [$exception->getMessage()]]);
        }

        if (! $request->applying()) {
            return new JsonResponse($plan->preview($actor));
        }

        $counts = $plan->counts();
        if ($counts[ArticleImportPlan::WRONG] > 0 && ! $request->skippingErrors()) {
            return new JsonResponse(['message' => ArticleText::get('import_has_errors'), 'code' => 'has_errors', ...$plan->preview($actor)], 409);
        }

        $done = $import->apply($plan, $actor->id);
        $audit->record('articles.imported', $actor->id, [
            'created' => $done['created'], 'updated' => $done['updated'], 'skipped' => $counts[ArticleImportPlan::WRONG], 'failed' => count($done['failed']),
        ]);

        return new JsonResponse([...$done, 'skipped' => $counts[ArticleImportPlan::WRONG], 'unchanged' => $counts[ArticleImportPlan::UNCHANGED]]);
    }
}
