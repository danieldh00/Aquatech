<?php

namespace App\Domains\Stock\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Stock\CountImport;
use App\Domains\Stock\CountSheet;
use App\Domains\Stock\StockText;
use App\Domains\Team\SensitiveData;
use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetException;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * POST /api/stock/count-import: check (and with apply: book) a stock count from Excel. The Import/export page sends
 * the .xlsx file (multipart `file`); cell texts as JSON `rows` work too. The server never trusts anything but the codes
 * and texts.
 */
final class CountImportController
{
    public function __invoke(CountImportRequest $request, CountImport $import, CountSheet $sheet, AuditLog $audit, XlsxWriter $writer): JsonResponse|Response
    {
        /** @var User $actor */
        $actor = $request->user();
        try {
            $bytes = $request->fileBytes();
            $rows = $bytes === null ? $request->rows() : $sheet->rows($bytes, $actor);
        } catch (SpreadsheetException $problem) {
            return new JsonResponse(['message' => $problem->getMessage(), 'errors' => ['file' => [$problem->getMessage()]]], 422);
        }
        $showPrices = ! SensitiveData::hides(SensitiveData::PURCHASE, $actor);
        if (! $showPrices) {
            // Without the right for cost prices the count uses the known price.
            $rows = array_map(static fn (array $row): array => [...$row, 'cost_price' => ''], $rows);
        }
        $results = $import->plan($rows, $showPrices);

        $counts = [CountImport::CHANGES => 0, CountImport::UNCHANGED => 0, CountImport::SKIPPED => 0, CountImport::ERROR => 0];
        foreach ($results as $result) {
            $counts[$result['status']]++;
        }
        if ($request->boolean('errors_file')) {
            return $this->errorFile($results, $writer);
        }
        $valueDifference = 0;
        $withoutPrice = 0;
        foreach ($results as $result) {
            if ($result['status'] !== CountImport::CHANGES) {
                continue;
            }
            if ($result['value_difference_cents'] === null) {
                $withoutPrice++;
            } else {
                $valueDifference += $result['value_difference_cents'];
            }
        }
        $preview = [
            'counts' => $counts,
            'totals' => ['value_difference_cents' => $valueDifference, 'without_price' => $withoutPrice],
            'rows' => array_map(static fn (array $result): array => [
                'line' => $result['line'],
                'code' => $result['code'],
                'name' => $result['name'],
                'status' => $result['status'],
                'problems' => $result['problems'],
                'warnings' => $result['warnings'],
                'changes' => $result['changes'],
                'value_difference_cents' => $result['value_difference_cents'],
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

    /**
     * The lines with an error as an Excel file (line, code, name, problems), so they can be fixed in the count file.
     *
     * @param  list<array<string, mixed>>  $results
     */
    private function errorFile(array $results, XlsxWriter $writer): Response
    {
        $rows = [];
        foreach ($results as $result) {
            if ($result['status'] === CountImport::ERROR) {
                $problems = [];
                foreach (is_array($result['problems']) ? $result['problems'] : [] as $problem) {
                    $problems[] = is_scalar($problem) ? (string) $problem : '';
                }
                $rows[] = [
                    is_numeric($result['line']) ? (int) $result['line'] : 0,
                    is_scalar($result['code']) ? (string) $result['code'] : '',
                    is_scalar($result['name']) ? (string) $result['name'] : '',
                    implode(' ', $problems),
                ];
            }
        }
        $bytes = $writer->build([['name' => 'Fouten', 'header' => ['Regel', 'Artikelcode', 'Naam', 'Fout'], 'rows' => $rows]]);

        return new Response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="telling-fouten-'.now()->timezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
