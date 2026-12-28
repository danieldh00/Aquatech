<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Transfer\ArticleImportPlan;
use App\Domains\Articles\Transfer\NewArticleImport;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Checks the file with new articles, writes it, or gives the rows with problems as an Excel file (`errors`).
 * Every step takes the same file again, so the server keeps nothing in between.
 */
final class ImportNewArticlesController
{
    public function __invoke(ImportArticlesRequest $request, NewArticleImport $import, AuditLog $audit): JsonResponse|Response
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $rows = $import->plan($request->bytes());
        } catch (SpreadsheetException $exception) {
            throw ValidationException::withMessages(['file' => [$exception->getMessage()]]);
        }

        if ($request->boolean('errors')) {
            return new Response($import->errorsFile($rows), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="import-fouten.xlsx"',
                'Cache-Control' => 'no-store',
            ]);
        }
        if (! $request->applying()) {
            return new JsonResponse($import->preview($rows));
        }

        $preview = $import->preview($rows);
        $wrong = $preview['counts'][ArticleImportPlan::WRONG];
        if ($wrong > 0 && ! $request->skippingErrors()) {
            return new JsonResponse(['message' => ArticleText::get('import_has_errors'), 'code' => 'has_errors', ...$preview], 409);
        }

        $done = $import->apply($rows, $actor->id);
        $audit->record('articles.imported', $actor->id, ['created' => $done['created'], 'updated' => $done['updated'], 'skipped' => $wrong, 'failed' => count($done['failed']), 'file' => 'nieuw']);

        return new JsonResponse([...$done, 'skipped' => $wrong, 'unchanged' => $preview['counts'][ArticleImportPlan::UNCHANGED]]);
    }
}
