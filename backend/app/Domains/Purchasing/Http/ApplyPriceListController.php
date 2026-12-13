<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PriceListImport;
use App\Domains\Suppliers\SupplierDirectory;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use Illuminate\Http\JsonResponse;

/**
 * Applies a checked price list: prices to the supplier links and, for the preferred supplier, to the articles (the sale
 * price follows the factor).
 */
final class ApplyPriceListController
{
    public function __invoke(PriceListRequest $request, string $supplier, SupplierDirectory $suppliers, PriceListImport $import, AuditLog $audit, XlsxReader $reader): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = $suppliers->find($supplier);
        abort_if($found === null, 404);
        $table = $request->table($reader);

        $outcome = $import->apply(
            $found['id'], $found['name'], $found['default_discount_pct'], $table['headers'], $table['rows'], $request->mapping(), $request->discountPct(), $request->effectiveOn(),
            ['exclude' => $request->lineNumbers('exclude'), 'overwrite' => $request->lineNumbers('overwrite'), 'links' => $request->links(),
                'creates' => $request->lineNumbers('creates'), 'archive' => $request->archive()],
            $request->fileName(), $actor->id,
        );
        $audit->record('purchasing.price_list_applied', $actor->id, [
            'supplier' => $found['name'], 'effective_on' => $outcome['effective_on'], 'changed' => $outcome['changed'], 'added' => $outcome['added'],
            'scheduled' => $outcome['scheduled'], 'linked' => $outcome['linked'], 'created' => $outcome['created'], 'archived' => $outcome['archived'],
        ]);

        return new JsonResponse($outcome);
    }
}
