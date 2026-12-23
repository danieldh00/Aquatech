<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Transfer\ArticleExport;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * All articles as an Excel file, in the columns of the import.
 */
final class ExportArticlesController
{
    public function __invoke(Request $request, ArticleExport $export): Response
    {
        return new Response($export->build($request->user()), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="artikelen-'.now()->timezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
