<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\CustomerReferences;
use App\Domains\Klanten\KlantenText;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Deletes customers for good, only for an administrator who types the password again (tight limit of its own, also
 * against guessing the password). Every customer is judged on its own: a customer with a sign-in or with any document
 * stays (retention duty) and comes back in `blocked` with the reason; the rest of the selection is deleted. The check
 * and the delete run in one transaction on locked rows, so a document made in between cannot be lost.
 */
final class DeleteCustomersController
{
    public function __invoke(DeleteCustomersRequest $request, AuditLog $audit, CustomerReferences $references): JsonResponse
    {
        AdminOnly::orForbidden($request);
        /** @var User $actor */
        $actor = $request->user();
        if (! Hash::check($request->string('password')->toString(), $actor->password)) {
            $audit->record('klanten.customers_delete_refused', $actor->id, ['reason' => 'password']);
            throw ValidationException::withMessages(['password' => [KlantenText::get('erase_password_wrong')]]);
        }

        $ids = $request->ids();
        $blocked = [];
        $deleted = [];
        DB::transaction(function () use ($ids, $references, &$blocked, &$deleted): void {
            $found = [];
            foreach (Customer::query()->select(Customer::COLUMNS)->with('account')->whereIn('id', $ids)->lockForUpdate()->get() as $customer) {
                $found[$customer->id] = $customer;
            }
            $withDocuments = $references->withDocuments(array_keys($found));

            foreach ($ids as $id) {
                $customer = $found[$id] ?? null;
                $reason = match (true) {
                    $customer === null => KlantenText::get('bulk_not_found'),
                    CustomerData::loginOf($customer) !== CustomerData::LOGIN_NONE => KlantenText::get('delete_has_login'),
                    $customer->isAnonymized() || isset($withDocuments[$id]) => KlantenText::get('delete_has_documents'),
                    default => null,
                };
                if ($reason !== null) {
                    $blocked[] = ['id' => $id, 'name' => $customer->name ?? '', 'reason' => $reason];
                } else {
                    $deleted[] = $id;
                }
            }
            if ($deleted !== []) {
                $references->deleteOwned($deleted);
                Customer::query()->whereIn('id', $deleted)->delete();
            }
        });
        $audit->record('klanten.customers_bulk', $actor->id, ['action' => 'delete', 'done' => count($deleted), 'blocked' => count($blocked), 'deleted_ids' => implode(',', $deleted)]);

        return new JsonResponse(['action' => 'delete', 'done' => count($deleted), 'blocked' => $blocked]);
    }
}
