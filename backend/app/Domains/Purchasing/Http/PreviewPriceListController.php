<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PriceListImport;
use App\Domains\Suppliers\SupplierDirectory;
use App\Support\Spreadsheet\XlsxReader;
use Illuminate\Http\JsonResponse;

/**
 * Checks a price list of a supplier against the articles without writing anything.
 */
final class PreviewPriceListController
{
    public function __invoke(PriceListRequest $request, string $supplier, SupplierDirectory $suppliers, PriceListImport $import, XlsxReader $reader): JsonResponse
    {
        $found = $suppliers->find($supplier);
        abort_if($found === null, 404);
        $table = $request->table($reader);

        return new JsonResponse($import->preview($found['id'], $found['default_discount_pct'], $table['headers'], $table['rows'], $request->mapping(), $request->discountPct(), $request->effectiveOn()));
    }
}
