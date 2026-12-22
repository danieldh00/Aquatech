<?php

namespace App\Domains\Stock\Http;

use App\Domains\Stock\Booking\BookArticles;
use App\Domains\Stock\Booking\BookingTooLarge;
use App\Domains\Stock\Booking\BookSheetExport;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * GET /api/stock/book-sheet (same filter as book-lines): the Excel file of exactly the listed articles; the filled-in
 * file is the import of the page "Voorraad boeken" (Melding: TAK-0322).
 */
final class ExportBookSheetController
{
    public function __invoke(BookFilterRequest $request, BookArticles $articles, BookSheetExport $export): Response
    {
        try {
            $lines = $articles->select($request->categoryIds(), $request->supplierId(), $request->articleIds());
        } catch (BookingTooLarge $error) {
            throw ValidationException::withMessages(['categories' => [$error->getMessage()]]);
        }

        return new Response($export->build($lines, $request->user()), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="voorraad-boeken-'.now()->timezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
