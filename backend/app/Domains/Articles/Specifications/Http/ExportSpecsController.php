<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\Specifications\SpecTransfer;
use Illuminate\Http\Response;

/**
 * The specifications of a selection of articles as an Excel file, to fill in and read back.
 */
final class ExportSpecsController
{
    public function __invoke(ExportSpecsRequest $request, SpecTransfer $transfer): Response
    {
        return new Response($transfer->export($request->categoryId(), $request->brandId(), $request->supplierId(), $request->boolean('only_empty')), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="specificaties-'.now()->timezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
