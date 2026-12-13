<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\KlantenText;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Archives or restores a selection of customers in one go. Every customer is judged on its own, the rest still
 * happens: a customer that cannot be done stays as it is and comes back in `blocked` with the reason. Nothing is
 * deleted here (see DeleteCustomersController). A customer with an active or invited sign-in is not archived; an erased customer stays archived.
 */
final class BulkCustomersController
{
    public function __invoke(BulkCustomersRequest $request, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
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
}
