<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Import\CustomerImport;
use App\Domains\Klanten\Import\CustomerImportPlan;
use App\Domains\Klanten\KlantenText;
use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Checks an Excel file with customers, or writes it. Both steps take the same file, so the server keeps nothing in
 * between and the file that was checked is the file that is written (it is checked again).
 */
final class ImportCustomersController
{
    public function __invoke(ImportCustomersRequest $request, CustomerImport $import, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $plan = $import->plan($request->bytes(), AdminOnly::may($request));
        } catch (SpreadsheetException $exception) {
            throw ValidationException::withMessages(['file' => [$exception->getMessage()]]);
        }

        if (! $request->applying()) {
            return new JsonResponse($plan->preview());
        }

        $counts = $plan->counts();
        if ($counts[CustomerImportPlan::WRONG] > 0 && ! $request->skippingErrors()) {
            return new JsonResponse(['message' => KlantenText::get('import_has_errors'), 'code' => 'has_errors', ...$plan->preview()], 409);
        }

        $done = $import->apply($plan);
        $audit->record('klanten.customers_imported', $actor->id, [
            'created' => $done['created'], 'updated' => $done['updated'], 'skipped' => $counts[CustomerImportPlan::WRONG], 'failed' => count($done['failed']),
        ]);

        return new JsonResponse([...$done, 'skipped' => $counts[CustomerImportPlan::WRONG], 'unchanged' => $counts[CustomerImportPlan::UNCHANGED]]);
    }
}
