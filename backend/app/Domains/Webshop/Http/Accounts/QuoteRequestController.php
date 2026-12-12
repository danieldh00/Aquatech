<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\QuoteRequests\QuoteRequests;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * A signed-in business customer asks for a quote for the cart (ADR 0094). The customer comes from the shop session,
 * never from the body. 201 with the new concept, 200 with the earlier one for the same cart (duplicate), 409 when the
 * cart or the customer does not qualify.
 */
final class QuoteRequestController
{
    public function __invoke(QuoteRequestRequest $request, ShopCustomers $customers, CustomerDirectory $directory, QuoteRequests $requests, AuditLog $audit): JsonResponse
    {
        $user = $request->attributes->get('shop_user');
        abort_unless($user instanceof User, 401);

        $customer = $customers->ofUser($user->id);
        $profile = $customer === null ? null : $directory->pricingProfile($customer['id']);
        if ($customer === null || $profile === null) {
            return new JsonResponse(['message' => __('webshop.quote_request_not_possible'), 'code' => 'quote_request_not_possible'], 409);
        }

        // An OrderRefused renders itself (409 quote_request_not_possible).
        $made = $requests->request($user->id, $customer, Buyer::fromProfile($profile), $request->lines());
        if (! $made['duplicate']) {
            $audit->record('webshop.quote_requested', $user->id, ['quote' => $made['quote']->id, 'number' => $made['quote']->number]);
        }

        return new JsonResponse(
            ['quote' => ['id' => $made['quote']->id, 'number' => $made['quote']->number], 'duplicate' => $made['duplicate']],
            $made['duplicate'] ? 200 : 201,
        );
    }
}
