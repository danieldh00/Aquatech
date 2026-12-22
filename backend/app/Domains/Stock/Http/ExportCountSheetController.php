<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\Brand;
use App\Domains\Articles\Category;
use App\Domains\Stock\CountSheetExport;
use App\Domains\Suppliers\Supplier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * GET /api/stock/count-sheet?category=&supplier=&brand=&only_with_stock=1: the Excel sheet to count with, of one
 * category (and below), one supplier, one brand and/or only the articles with stock, or of everything. An unknown
 * filter value, or one of another organisation, is a 404.
 */
final class ExportCountSheetController
{
    public function __invoke(Request $request, CountSheetExport $export): Response
    {
        $categoryId = $this->knownId($request, 'category', Category::class);
        $supplierId = $this->knownId($request, 'supplier', Supplier::class);
        $brandId = $this->knownId($request, 'brand', Brand::class);

        return new Response($export->build($categoryId, $supplierId, $brandId, $request->boolean('only_with_stock'), $request->user()), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="tellijst-'.now()->timezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * The id of a filter value that exists in this organisation, null when the filter is not used.
     *
     * @param  class-string<Model>  $model
     */
    private function knownId(Request $request, string $key, string $model): ?string
    {
        $id = $request->query($key);
        if (! is_string($id) || $id === '') {
            return null;
        }
        abort_unless(Str::isUuid($id), 404);

        $foundId = $model::query()->select(['id'])->findOrFail($id)->getKey();

        return is_scalar($foundId) ? (string) $foundId : '';
    }
}
