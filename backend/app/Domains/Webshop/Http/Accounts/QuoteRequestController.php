<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Settings\Spam\SpamGuard;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\Http\ThrottleShopVisitors;
use App\Domains\Webshop\QuoteRequests\QuoteRequests;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A signed-in business customer asks for a quote for the cart (ADR 0094). The customer comes from the shop session,
 * never from the body. 201 with the new concept, 200 with the earlier one for the same cart (duplicate), 409 when the
 * cart or the customer does not qualify. At most PER_DAY new quotes per account a day and PER_DAY_TOTAL for the
 * organisation (429 `quote_request_daily_limit`), plus SpamGuard (ADR 0121) for what the shop relays.
 */
final class QuoteRequestController
{
    public const int PER_DAY = 10;

    public const int PER_DAY_TOTAL = 100;

    public function __invoke(QuoteRequestRequest $request, ShopCustomers $customers, CustomerDirectory $directory, QuoteRequests $requests, AuditLog $audit, SpamGuard $spam): JsonResponse
    {
        $user = $request->attributes->get('shop_user');
        abort_unless($user instanceof User, 401);
        $refusal = $spam->check($request, 'quote_request', ThrottleShopVisitors::visitorOf($request), null, false);
        if ($refusal !== null) {
            return SpamGuard::response($refusal);
        }
        $daily = ['shop-quote-requests:account:'.$user->id => self::PER_DAY, 'shop-quote-requests:all' => self::PER_DAY_TOTAL];
        foreach ($daily as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return new JsonResponse(['message' => __('webshop.quote_request_daily_limit'), 'code' => 'quote_request_daily_limit'], 429);
            }
        }

        $customer = $customers->ofUser($user->id);
        $profile = $customer === null ? null : $directory->pricingProfile($customer['id']);
        if ($customer === null || $profile === null) {
            return new JsonResponse(['message' => __('webshop.quote_request_not_possible'), 'code' => 'quote_request_not_possible'], 409);
        }

        // An OrderRefused renders itself (409 quote_request_not_possible).
        $made = $requests->request($user->id, $customer, Buyer::fromProfile($profile), $request->lines(), $request->project());
        if (! $made['duplicate']) {
            foreach (array_keys($daily) as $key) {
                RateLimiter::hit($key, 86400);
            }
            $audit->record('webshop.quote_requested', $user->id, ['quote' => $made['quote']->id, 'number' => $made['quote']->number]);
        }

        return new JsonResponse(
            ['quote' => ['id' => $made['quote']->id, 'number' => $made['quote']->number], 'duplicate' => $made['duplicate']],
            $made['duplicate'] ? 200 : 201,
        );
    }
}
