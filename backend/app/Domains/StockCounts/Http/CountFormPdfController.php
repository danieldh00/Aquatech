<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Settings\DocumentFrames;
use App\Domains\StockCounts\CountPdf;
use App\Domains\StockCounts\StockCounts;
use App\Models\User;
use Illuminate\Http\Response;

/**
 * GET /api/stock-counts/{count}/form.pdf: the blank count form per location. Never holds an expected quantity or a price.
 */
final class CountFormPdfController
{
    public function __invoke(CountDocumentRequest $request, string $count, StockCounts $counts, DocumentFrames $frames, AuditLog $audit): Response
    {
        $found = CountLookup::count($count);
        $lines = $counts->compute($found, $found->lines()->orderBy('location')->orderBy('code')->get());
        $pdf = CountPdf::form($frames->make('Telformulier '.$found->number), $found, $lines, $request->location());
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('stock_count.form', $actor->id, ['count' => $found->number]);

        return CountPdfResponse::make($pdf, 'Telformulier '.$found->number.'.pdf');
    }
}
