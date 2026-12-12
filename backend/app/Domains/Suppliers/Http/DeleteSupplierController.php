<?php

namespace App\Domains\Suppliers\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Suppliers\Supplier;
use App\Domains\Suppliers\SupplierText;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a supplier that nothing refers to. A supplier with linked articles (or later purchase orders) is kept by
 * the foreign keys of those domains; the user is told to archive it instead.
 */
final class DeleteSupplierController
{
    /** PostgreSQL: foreign key violation. */
    private const string FOREIGN_KEY_VIOLATION = '23503';

    public function __invoke(Request $request, Supplier $supplier, AuditLog $audit): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            DB::transaction(function () use ($supplier): void {
                $supplier->contacts()->delete();
                $supplier->delete();
            });
        } catch (QueryException $error) {
            if ($error->getCode() === self::FOREIGN_KEY_VIOLATION) {
                throw ValidationException::withMessages(['supplier' => [SupplierText::get('in_use')]]);
            }
            throw $error;
        }

        $audit->record('suppliers.deleted', $actor->id, ['supplier' => $supplier->id, 'name' => $supplier->name]);

        return new Response(status: 204);
    }
}
