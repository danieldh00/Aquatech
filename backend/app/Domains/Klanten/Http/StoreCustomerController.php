<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\VatChecker;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Adds a customer without sign-in. A business customer gets business prices, so only an administrator makes one.
 * A VAT number is checked with VIES right away; VIES being down never stops the save.
 */
final class StoreCustomerController
{
    public function __invoke(StoreCustomerRequest $request, VatChecker $vat, AuditLog $audit): JsonResponse
    {
        $fields = $request->customerFields();
        if ($fields['customer_group'] === Customer::BUSINESS) {
            AdminOnly::orForbidden($request);
        }
        /** @var User $actor */
        $actor = $request->user();

        $customer = new Customer;
        $customer->forceFill($fields)->save();
        if ($customer->vat_number !== null) {
            $vat->recordOn($customer);
        }
        $customer->setRelation('account', null);

        $audit->record('klanten.customer_created', $actor->id, ['target' => $customer->id, 'group' => $customer->customer_group]);

        return new JsonResponse(['customer' => CustomerData::from($customer)], 201);
    }
}
