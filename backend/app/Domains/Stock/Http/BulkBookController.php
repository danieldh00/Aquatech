<?php

namespace App\Domains\Stock\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Stock\Booking\BookSheet;
use App\Domains\Stock\Booking\BulkBooking;
use App\Domains\Stock\CountImport;
use App\Domains\Stock\StockText;
use App\Domains\Team\SensitiveData;
use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetException;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/stock/bulk-book: check (and with apply: book) a receipt, write-off or count for many articles at once
 * (Melding: TAK-0322), from the lines of the page or from the filled-in Excel file. One movement per article, through
 * the same ledger as the block "Mutatie boeken". The preview has the shape of the Excel count check.
 */
final class BulkBookController
{
    public function __invoke(BulkBookRequest $request, BulkBooking $booking, BookSheet $sheet, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        try {
            $bytes = $request->fileBytes();
            $rows = $bytes === null ? $request->rows() : $sheet->rows($bytes, $actor);
        } catch (SpreadsheetException $problem) {
            return new JsonResponse(['message' => $problem->getMessage(), 'errors' => ['file' => [$problem->getMessage()]]], 422);
        }
        if (SensitiveData::hides(SensitiveData::PURCHASE, $actor)) {
            // Without the right for cost prices the booking uses the known price; a price sent along is ignored. The same goes
            // for the supplier line of the article, which that person cannot change on the article either.
            $rows = array_map(static fn (array $row): array => [...$row, 'cost_price' => '', 'transport' => '', 'supplier_code' => '', 'manufacturer_code' => '', 'order_qty' => ''], $rows);
        }
        $plans = $booking->plan($request->kind(), $rows);

        $counts = [CountImport::CHANGES => 0, CountImport::UNCHANGED => 0, CountImport::SKIPPED => 0, CountImport::ERROR => 0];
        $valueDifference = 0;
        $withoutPrice = 0;
        $freight = 0;
        foreach ($plans as $plan) {
            $counts[$plan['status']]++;
            $freight += $plan['freight_cents'] ?? 0;
            if ($plan['status'] === CountImport::CHANGES && (($plan['delta'] !== null && $plan['delta'] !== 0) || $plan['layer_id'] !== null)) {
                if ($plan['value_difference_cents'] === null) {
                    $withoutPrice++;
                } else {
                    $valueDifference += $plan['value_difference_cents'];
                }
            }
        }
        $preview = [
            'counts' => $counts,
            'totals' => ['value_difference_cents' => $valueDifference, 'without_price' => $withoutPrice, 'freight_cents' => $freight],
            'rows' => array_map(static fn (array $plan): array => [
                'line' => $plan['line'],
                'code' => $plan['code'],
                'name' => $plan['name'],
                'status' => $plan['status'],
                'problems' => $plan['problems'],
                'warnings' => $plan['warnings'],
                'changes' => $plan['changes'],
                'value_difference_cents' => $plan['value_difference_cents'],
            ], $plans),
        ];
        if (! $request->applies()) {
            return new JsonResponse($preview);
        }
        if ($counts[CountImport::ERROR] > 0 && ! $request->skipErrors()) {
            return new JsonResponse(['message' => StockText::get('import_has_errors'), 'code' => 'has_errors', ...$preview], 409);
        }
        $done = $booking->apply($request->kind(), $request->reason(), $request->note(), $plans, $actor, $request->batch());
        $audit->record('stock.bulk_booked', $actor->id, ['kind' => $request->kind(), 'booked' => $done['updated'], 'skipped' => $counts[CountImport::SKIPPED], 'errors' => $counts[CountImport::ERROR], 'failed' => count($done['failed'])]);

        return new JsonResponse([...$done, 'skipped' => $counts[CountImport::SKIPPED] + $counts[CountImport::ERROR], 'unchanged' => $counts[CountImport::UNCHANGED]]);
    }
}
