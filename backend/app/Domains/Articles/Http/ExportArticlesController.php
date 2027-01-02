<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Transfer\ArticleExport;
use App\Support\Spreadsheet\SpreadsheetException;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * All articles, or a selection, as an Excel file in the columns of the import.
 */
final class ExportArticlesController
{
    public function __invoke(ExportArticlesRequest $request, ArticleExport $export): Response
    {
        try {
            $file = $export->build($request->user(), $request->selection());
        } catch (SpreadsheetException $exception) {
            throw ValidationException::withMessages(['search' => [$exception->getMessage()]]);
        }

        return new Response($file, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="artikelen-'.now()->timezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
