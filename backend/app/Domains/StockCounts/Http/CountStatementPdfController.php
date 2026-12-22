<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Settings\DocumentFrames;
use App\Domains\StockCounts\CountPdf;
use App\Domains\StockCounts\StockCounts;
use App\Domains\Team\SensitiveData;
use App\Models\User;
use Illuminate\Http\Response;

/**
 * GET /api/stock-counts/{count}/statement.pdf: the count statement for the bookkeeper and the manager (contains prices).
 */
final class CountStatementPdfController
{
    public function __invoke(CountDocumentRequest $request, string $count, StockCounts $counts, DocumentFrames $frames, AuditLog $audit): Response
    {
        $found = CountLookup::count($count);
        $lines = $counts->compute($found, $found->lines()->orderBy('location')->orderBy('code')->get());
        $pdf = CountPdf::statement($frames->make('Telstaat '.$found->number), $found, $lines, $counts->totals($lines), $request->onlyDifferences(), ! SensitiveData::hides(SensitiveData::PURCHASE, $request->user()));
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('stock_count.statement', $actor->id, ['count' => $found->number]);

        return CountPdfResponse::make($pdf, 'Telstaat '.$found->number.'.pdf');
    }
}
