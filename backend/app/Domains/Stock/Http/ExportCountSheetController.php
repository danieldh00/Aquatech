<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\Category;
use App\Domains\Stock\CountSheetExport;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * GET /api/stock/count-sheet?category=: the Excel sheet to count with, of one category (and below) or of everything.
 * An unknown category, or one of another organisation, is a 404.
 */
final class ExportCountSheetController
{
    public function __invoke(Request $request, CountSheetExport $export): Response
    {
        $categoryId = $request->query('category');
        $category = null;
        if (is_string($categoryId) && $categoryId !== '') {
            abort_unless(Str::isUuid($categoryId), 404);
            $category = Category::query()->select(['id'])->findOrFail($categoryId);
        }

        return new Response($export->build($category?->id), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="tellijst-'.now()->timezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
