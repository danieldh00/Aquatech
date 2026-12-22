<?php

namespace App\Domains\Webshop\Http\OnAccount;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Http\AdminOnly;
use App\Domains\Webshop\OnAccount\OnAccount;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/customers/{customer}/on-account: an administrator switches ordering on account on or off for a customer.
 */
final class UpdateOnAccountController
{
    public function __invoke(UpdateOnAccountRequest $request, string $customer, OnAccount $onAccount, AuditLog $audit): JsonResponse
    {
        AdminOnly::orForbidden($request);
        abort_if($onAccount->terms($customer) === null, 404);
        $limit = $request->validated('limit_cents');
        $limit = is_numeric($limit) ? (int) $limit : null;
        $onAccount->save($customer, $request->boolean('allowed'), $limit);
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('klant_op_rekening', $actor->id, ['customer' => $customer, 'allowed' => $request->boolean('allowed'), 'limit_cents' => $limit]);

        return new JsonResponse(['on_account' => [...(array) $onAccount->terms($customer), ...$onAccount->position($customer)]]);
    }
}
