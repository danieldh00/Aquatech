<?php

namespace App\Domains\Suppliers\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\VatNumber;
use App\Domains\Suppliers\Supplier;
use App\Domains\Suppliers\SupplierCodes;
use App\Domains\Team\Rights;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Changes a supplier; the contact persons are replaced by the list in the request.
 */
final class UpdateSupplierController
{
    public function __invoke(SupplierRequest $request, Supplier $supplier, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        DB::transaction(function () use ($request, $supplier, $actor): void {
            $values = $request->values();
            // The code is kept unless an admin sends another one; a supplier without a code gets the next free number.
            if ($values['code'] === '' || ! $actor->hasRight('inkoop.volledig')) {
                $values['code'] = $supplier->code !== '' ? $supplier->code : SupplierCodes::next();
            } else {
                SupplierCodes::lock();
                SupplierCodes::assertFree((string) $values['code'], $supplier->id);
            }
            $supplier->fill($values);
            $before = $supplier->getOriginal('vat_no');
            // A changed VAT number was not checked yet: the earlier VIES result no longer applies.
            if (VatNumber::normalize(is_string($before) ? $before : null) !== VatNumber::normalize($supplier->vat_no)) {
                $supplier->forceFill(['vat_status' => null, 'vat_checked_at' => null, 'vat_name' => null]);
            }
            $supplier->save();
            $supplier->contacts()->delete();
            $supplier->contacts()->createMany($request->contacts());
        });

        $audit->record('suppliers.updated', $actor->id, ['supplier' => $supplier->id, 'name' => $supplier->name]);
        $supplier->load('contacts');

        return new JsonResponse(SupplierData::detail($supplier));
    }
}
