<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Brings an archived customer back into the list.
 */
final class RestoreCustomerController
{
    public function __invoke(Request $request, Customer $customer, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $customer->load('account');

        if ($customer->isArchived()) {
            $customer->forceFill(['archived_at' => null])->save();
            $audit->record('klanten.customer_restored', $actor->id, ['target' => $customer->id]);
        }

        return new JsonResponse(CustomerCard::of($request, $customer));
    }
}
