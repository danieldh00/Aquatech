<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Transfer\NewArticleImport;
use Illuminate\Http\Response;

/**
 * The example file for importing new articles (Excel): twelve columns, an explanation and the allowed values.
 */
final class NewImportTemplateController
{
    public function __invoke(NewArticleImport $import): Response
    {
        return new Response($import->template(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="nieuwe-artikelen-sjabloon.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
