<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Transfer\ArticleImport;
use Illuminate\Http\Response;

/**
 * The example file for the article import (Excel): the headings and a sheet that explains every column.
 */
final class ImportTemplateController
{
    public function __invoke(ArticleImport $import): Response
    {
        return new Response($import->template(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="artikelen-voorbeeld.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
