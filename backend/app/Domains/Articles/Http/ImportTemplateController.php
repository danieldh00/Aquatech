<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Transfer\ArticleImport;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The example file for the article import (Excel): the headings and a sheet that explains every column.
 */
final class ImportTemplateController
{
    public function __invoke(Request $request, ArticleImport $import): Response
    {
        return new Response($import->template($request->user()), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="artikelen-voorbeeld.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
