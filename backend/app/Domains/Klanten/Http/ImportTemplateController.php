<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\Import\CustomerImport;
use Illuminate\Http\Response;

/**
 * The example file for the customer import (Excel), with an explanation sheet.
 */
final class ImportTemplateController
{
    public function __invoke(CustomerImport $import): Response
    {
        return new Response($import->template(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="klanten-voorbeeld.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
