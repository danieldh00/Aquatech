<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\KlantenText;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Archives or restores a selection of customers in one go. Every customer is judged on its own, the rest still
 * happens: a customer that cannot be done stays as it is and comes back in `blocked` with the reason. Nothing is
 * deleted unless the administrator asks for it with the password again and the customer has no documents. A customer with an active or invited sign-in is not archived; an erased customer stays archived.
 */
final class BulkCustomersController
{
    public function __invoke(BulkCustomersRequest $request, AuditLog $audit, CustomerReferences $references): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if ($request->action() === BulkCustomersRequest::DELETE) {
            return $this->delete($request, $actor, $audit, $references);
        }
        $archive = $request->action() === BulkCustomersRequest::ARCHIVE;

        $ids = $request->ids();
        $found = [];
        foreach (Customer::query()->select(Customer::COLUMNS)->with('account')->whereIn('id', $ids)->get() as $customer) {
            $found[$customer->id] = $customer;
        }

        $blocked = [];
        $change = [];
        foreach ($ids as $id) {
            $customer = $found[$id] ?? null;
            $reason = match (true) {
                $customer === null => KlantenText::get('bulk_not_found'),
                $archive && ! $customer->isArchived() && in_array(CustomerData::loginOf($customer), [CustomerData::LOGIN_ACTIVE, CustomerData::LOGIN_INVITED], true) => KlantenText::get('archive_has_login'),
                ! $archive && $customer->isAnonymized() => KlantenText::get('anonymized_locked'),
                default => null,
            };
            if ($reason !== null) {
                $blocked[] = ['id' => $id, 'name' => $customer->name ?? '', 'reason' => $reason];
            } elseif ($customer->isArchived() !== $archive) {
                $change[] = $id;
            }
        }

        if ($change !== []) {
            Customer::query()->whereIn('id', $change)->update(['archived_at' => $archive ? now() : null]);
        }
        $audit->record('klanten.customers_bulk', $actor->id, ['action' => $request->action(), 'done' => count($change), 'blocked' => count($blocked)]);

        return new JsonResponse(['action' => $request->action(), 'done' => count($change), 'blocked' => $blocked]);
    }

    /**
     * Deletes customers for good, only for an administrator who types the password again. A customer with a sign-in or
     * with any document stays (retention duty) and comes back with the reason; the rest of the selection is deleted.
     */
    private function delete(BulkCustomersRequest $request, User $actor, AuditLog $audit, CustomerReferences $references): JsonResponse
    {
        AdminOnly::orForbidden($request);
        if (! Hash::check($request->string('password')->toString(), $actor->password)) {
            $audit->record('klanten.customers_delete_refused', $actor->id, ['reason' => 'password']);
            throw ValidationException::withMessages(['password' => [KlantenText::get('erase_password_wrong')]]);
        }

        $ids = $request->ids();
        $found = [];
        foreach (Customer::query()->select(Customer::COLUMNS)->with('account')->whereIn('id', $ids)->get() as $customer) {
            $found[$customer->id] = $customer;
        }
        $withDocuments = $references->withDocuments(array_keys($found));

        $blocked = [];
        $delete = [];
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
                $delete[] = $id;
            }
        }

        if ($delete !== []) {
            DB::transaction(function () use ($delete, $references): void {
                $references->deleteOwned($delete);
                Customer::query()->whereIn('id', $delete)->delete();
            });
        }
        $audit->record('klanten.customers_bulk', $actor->id, ['action' => BulkCustomersRequest::DELETE, 'done' => count($delete), 'blocked' => count($blocked)]);

        return new JsonResponse(['action' => BulkCustomersRequest::DELETE, 'done' => count($delete), 'blocked' => $blocked]);
    }
}
