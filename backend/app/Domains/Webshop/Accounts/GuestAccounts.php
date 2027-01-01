<?php

namespace App\Domains\Webshop\Accounts;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * A guest makes an account after a paid order (ADR 0091), shared by the API route (CreateGuestAccountController) and
 * the shop form Laravel handles itself (Melding: TAK-0181): name and e-mail address of the order, only a password. The
 * account is a new private customer, made as in registering (same limit, same e-mail confirmation); only this order is
 * linked to it. An address that already has an account is refused and nothing is linked: an order is never linked to an
 * existing account by its e-mail address. The guest token of the order is wiped: the order now belongs to the account.
 */
final class GuestAccounts
{
    public function __construct(
        private readonly ShopCustomers $customers,
        private readonly ShopSessions $sessions,
        private readonly AccountLinks $links,
        private readonly AuditLog $audit,
    ) {}

    /**
     * Makes the account and links the order. The caller checked access to the order and the password rules.
     *
     * @param  WebOrder  $order  The guest order (no customer yet).
     * @param  string  $password  The chosen password.
     * @param  string  $visitor  The visitor the registration limit counts.
     * @return array{status: int, code?: string, message?: string, user?: User, pending?: bool, session?: string|null}
     */
    public function create(WebOrder $order, string $password, string $visitor): array
    {
        if ($order->status === WebOrder::CANCELLED || $order->paid_at === null) {
            return ['status' => 409, 'code' => 'order_not_paid', 'message' => __('webshop.guest_account_unpaid')];
        }
        if (AccountLimit::exceeded('shop-register:'.$visitor, 5, 3600)) {
            return ['status' => 429, 'code' => 'rate_limited', 'message' => __('webshop.too_many_requests')];
        }
        $pending = $this->links->verificationRequired();
        $input = [
            'name' => $order->name,
            'email' => mb_strtolower(trim($order->email)),
            'password' => $password,
            'phone' => null,
            'company_name' => null,
            'kvk_number' => null,
            'vat_number' => null,
        ];
        $user = DB::transaction(function () use ($input, $pending, $order): User|string {
            // The order row stays locked until the account exists and the order is linked: two requests at once link it once.
            $free = WebOrder::query()->whereKey($order->id)->whereNull('customer_id')->lockForUpdate()->value('id');
            if ($free === null) {
                return 'order_not_found';
            }
            $user = $this->customers->register($input, canMail: $pending);
            if (is_string($user)) {
                return $user;
            }
            $customerId = $this->customers->ofUser($user->id)['id'] ?? throw new LogicException('A registered shop account has no customer.');
            // An order has a customer or a guest token, never both (web_orders_owner_check): the token stops working.
            WebOrder::query()->whereKey($order->id)->update(['customer_id' => $customerId, 'guest_token_hash' => null, 'guest_token_sealed' => null]);

            return $user;
        });
        if ($user === 'order_not_found') {
            return ['status' => 404, 'code' => 'order_not_found', 'message' => __('webshop.order_not_found')];
        }
        if (is_string($user)) {
            return ['status' => 409, 'code' => $user, 'message' => __('webshop.'.$user)];
        }
        $this->audit->record('webshop.guest_account', $user->id, ['order' => $order->number]);
        if ($pending) {
            $this->links->sendVerification($user);

            return ['status' => 201, 'user' => $user, 'pending' => true, 'session' => null];
        }

        return ['status' => 201, 'user' => $user, 'pending' => false, 'session' => $this->sessions->start($user)];
    }
}
