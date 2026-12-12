<?php

namespace App\Domains\Stock\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Stock\CountImport;
use App\Domains\Stock\CountSheet;
use App\Domains\Stock\StockText;
use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetException;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/stock/count-import: check (and with apply: book) a stock count from Excel. The Import/export page sends
 * the .xlsx file (multipart `file`); cell texts as JSON `rows` work too. The server never trusts anything but the codes
 * and texts.
 */
final class CountImportController
{
    public function __invoke(CountImportRequest $request, CountImport $import, CountSheet $sheet, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        try {
            $bytes = $request->fileBytes();
            $rows = $bytes === null ? $request->rows() : $sheet->rows($bytes);
        } catch (SpreadsheetException $problem) {
            return new JsonResponse(['message' => $problem->getMessage(), 'errors' => ['file' => [$problem->getMessage()]]], 422);
        }
        $results = $import->plan($rows);

        $counts = [CountImport::CHANGES => 0, CountImport::UNCHANGED => 0, CountImport::SKIPPED => 0, CountImport::ERROR => 0];
        foreach ($results as $result) {
            $counts[$result['status']]++;
        }
        $preview = [
            'counts' => $counts,
            'rows' => array_map(static fn (array $result): array => [
                'line' => $result['line'],
                'code' => $result['code'],
                'name' => $result['name'],
                'status' => $result['status'],
                'problems' => $result['problems'],
                'warnings' => $result['warnings'],
                'changes' => $result['changes'],
            ], $results),
        ];
        if (! $request->applies()) {
            return new JsonResponse($preview);
        }
        if ($counts[CountImport::ERROR] > 0 && ! $request->skipErrors()) {
            return new JsonResponse(['message' => StockText::get('import_has_errors'), 'code' => 'has_errors', ...$preview], 409);
        }
        $done = $import->apply($results, $actor);
        $audit->record('stock.count_import', $actor->id, ['booked' => $done['updated'], 'skipped' => $counts[CountImport::SKIPPED], 'errors' => $counts[CountImport::ERROR], 'failed' => count($done['failed'])]);

        return new JsonResponse([...$done, 'skipped' => $counts[CountImport::SKIPPED] + $counts[CountImport::ERROR], 'unchanged' => $counts[CountImport::UNCHANGED]]);
    }
}
