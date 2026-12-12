<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Webshop\Accounts\AccountData;
use App\Domains\Webshop\Accounts\AccountLimit;
use App\Domains\Webshop\Accounts\AccountLinks;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\Http\ThrottleShopVisitors;
use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * A guest makes an account after a paid order (ADR 0091): name and e-mail address of the order, only a password. The
 * account is a new private customer, made as in registering (same limit, same e-mail confirmation); only this order
 * is linked to it. An address that already has an account gets 409 and nothing is linked: an order is never linked
 * to an existing account by its e-mail address, because the guest never proved that address is theirs. The guest token
 * of the order is wiped: from now on the order belongs to the account (ADR 0091).
 */
final class CreateGuestAccountController
{
    public function __invoke(GuestAccountRequest $request, string $order, ShopCustomers $customers, ShopSessions $sessions, AccountLinks $links, AuditLog $audit): JsonResponse
    {
        $found = OrderData::find($order);
        // Only a guest order with its own token; an order that already has a customer is not a guest order any more.
        if ($found === null || $found->customer_id !== null || ! OrderAccess::allows($found, $request)) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'order_not_found'], 404);
        }
        if ($found->status === WebOrder::CANCELLED || $found->paid_at === null) {
            return new JsonResponse(['message' => __('webshop.guest_account_unpaid'), 'code' => 'order_not_paid'], 409);
        }
        if (AccountLimit::exceeded('shop-register:'.ThrottleShopVisitors::visitorOf($request), 5, 3600)) {
            return AccountLimit::refused();
        }
        $pending = $links->verificationRequired();
        $input = [
            'name' => $found->name,
            'email' => mb_strtolower(trim($found->email)),
            'password' => $request->string('password')->value(),
            'phone' => null,
            'company_name' => null,
            'kvk_number' => null,
            'vat_number' => null,
        ];
        $user = DB::transaction(function () use ($customers, $input, $pending, $found): User|string {
            // The order row stays locked until the account exists and the order is linked: two requests at once link it once.
            $free = WebOrder::query()->whereKey($found->id)->whereNull('customer_id')->lockForUpdate()->value('id');
            if ($free === null) {
                return 'order_not_found';
            }
            $user = $customers->register($input, ! $pending);
            if ($user === null) {
                return 'email_taken';
            }
            $customerId = $customers->ofUser($user->id)['id'] ?? throw new LogicException('A registered shop account has no customer.');
            // An order has a customer or a guest token, never both (web_orders_owner_check): the token stops working.
            WebOrder::query()->whereKey($found->id)->update(['customer_id' => $customerId, 'guest_token_hash' => null, 'guest_token_sealed' => null]);

            return $user;
        });
        if ($user === 'order_not_found') {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'order_not_found'], 404);
        }
        if (is_string($user)) {
            return new JsonResponse(['message' => __('webshop.email_taken'), 'code' => 'email_taken'], 409);
        }
        $audit->record('webshop.guest_account', $user->id, ['order' => $found->number]);

        if ($pending) {
            $links->sendVerification($user);

            return new JsonResponse(['pending_verification' => true, 'session' => null, 'account' => AccountData::of($user, $customers)], 201);
        }

        return new JsonResponse(['pending_verification' => false, 'session' => $sessions->start($user), 'account' => AccountData::of($user, $customers)], 201);
    }
}
