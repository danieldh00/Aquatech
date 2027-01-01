<?php

namespace App\Domains\Webshop\Accounts;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Settings\Spam\SpamGuard;
use App\Domains\Webshop\Insights\ShopFunnel;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Registers a shop account (ADR 0048): a user with the role klant and a linked customer. Shared by the API route
 * (RegisterController, the old storefront calls it) and the shop forms Laravel handles itself (Melding: TAK-0181), so
 * both follow the same limit, spam checks, confirmation mail and audit. When the shop can mail, the address has to be
 * confirmed first (no session yet); otherwise the account is signed in at once.
 */
final class ShopRegistration
{
    public function __construct(
        private readonly ShopCustomers $customers,
        private readonly ShopSessions $sessions,
        private readonly AccountLinks $links,
        private readonly AuditLog $audit,
        private readonly SpamGuard $spam,
        private readonly ShopFunnel $funnel,
        private readonly BusinessRequestNotice $notice,
    ) {}

    /**
     * Registers the account, after the limit per visitor and SpamGuard (honeypot `website` and fill time `form_ms` of $spamInput).
     *
     * @param  array{name: string, email: string, password: string, phone: string|null, company_name: string|null, kvk_number: string|null, vat_number: string|null}  $input  Validated input.
     * @param  string  $visitor  The visitor as a hash (ThrottleShopVisitors::visitorOf).
     * @param  Request  $spamInput  The request whose fields `website`, `form_ms` (and `captcha_token`) SpamGuard reads.
     * @return array{status: int, message?: string, code?: string, spam?: bool, user?: User, session?: string|null, pending?: bool}
     *                                                                                                                              201 with the user (and its session unless pending), or the refusal.
     */
    public function register(array $input, string $visitor, Request $spamInput): array
    {
        if (AccountLimit::exceeded('shop-register:'.$visitor, 5, 3600)) {
            return ['status' => 429, 'message' => __('webshop.too_many_requests'), 'code' => 'rate_limited'];
        }
        $refusal = $this->spam->check($spamInput, 'register', $visitor, $input['email'], true, false);
        if ($refusal !== null) {
            return ['status' => $refusal['status'], 'message' => $refusal['message'], 'code' => $refusal['error'], 'spam' => true];
        }
        $pending = $this->links->verificationRequired();
        $user = $this->customers->register($input, canMail: $pending);
        if (is_string($user)) {
            return ['status' => 409, 'message' => __('webshop.'.$user), 'code' => $user];
        }
        $this->funnel->count('signup');
        $this->audit->record('webshop.registered', $user->id, ['business_requested' => $input['company_name'] !== null]);
        if ($input['company_name'] !== null) {
            $this->notice->send($input['company_name'], $input['name'], $input['email'], $input['kvk_number'], $input['vat_number']);
        }
        if ($pending) {
            $this->links->sendVerification($user);

            return ['status' => 201, 'user' => $user, 'session' => null, 'pending' => true];
        }

        return ['status' => 201, 'user' => $user, 'session' => $this->sessions->start($user), 'pending' => false];
    }
}
