<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Settings\Modules;
use App\Domains\Webshop\Accounts\ShopProfile;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * The visitor of a shop form handled by Laravel (Melding: TAK-0176): the signed-in shop account from the storefront's own
 * session cookie, its customer and buyer, the guest tokens of orders the browser remembers, and whether ordering is on.
 * Everything comes from the browser's httpOnly cookies, never from a header or field the visitor can set; the same rules
 * as the old storefront (hub/backend/src/webshop/api-web-orders.js accessOf, guest-orders.js readGrants).
 */
final class ShopVisitor
{
    /** The cookie with the guest tokens of the new shop (api-web-orders.js) and the one of orders taken over from the old app. */
    private const GUEST_COOKIES = ['aquatech_shopgast', 'aquatech_gastbestelling'];

    /** An order id as the storefront accepts it (lower-case uuid). */
    public const ORDER_ID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    /** A guest token of the new shop (gst_…) or of an order taken over from the old app (43 characters base64url). */
    private const TOKEN = '/^(gst_[A-Za-z0-9]{40}|[A-Za-z0-9_-]{43})$/';

    /** At most this many remembered guest orders per cookie, as the storefront keeps them. */
    private const MAX_REMEMBERED = 5;

    public function __construct(
        private readonly ShopProfile $profile,
        private readonly ShopCustomers $customers,
        private readonly CustomerDirectory $directory,
    ) {}

    /**
     * Whether the shop takes orders: the modules Webshop and "Bestellen en afrekenen" are on.
     */
    public function orderingOn(): bool
    {
        $modules = self::modules();

        return $modules->isOn('webshop') && $modules->isOn('webshop-bestellen');
    }

    /**
     * Whether the shop's own quotes in Mijn account are on (module webshop-offerte), as the quote API decides.
     */
    public function quotesOn(): bool
    {
        return self::modules()->isOn('webshop-offerte');
    }

    /**
     * The signed-in shop account, or null.
     */
    public function user(Request $request): ?User
    {
        return $this->profile->userOf($request);
    }

    /**
     * The customer of a signed-in account with the buyer its prices follow, or null for staff and accounts without customer.
     *
     * @return array{id: string, buyer: Buyer}|null
     */
    public function customer(User $user): ?array
    {
        $customer = $this->customers->ofUser($user->id);
        $profile = $customer === null ? null : $this->directory->pricingProfile($customer['id']);
        if ($customer === null || $profile === null || ! $this->profile->isCustomer($user)) {
            return null;
        }

        return ['id' => (string) $customer['id'], 'buyer' => Buyer::fromProfile($profile)];
    }

    /**
     * Whether the request came over https (behind the tunnel: X-Forwarded-Proto), as the storefront decides its cookie names.
     */
    /**
     * The module switches, read fresh: the router keeps a controller (and so this visitor) between requests in a
     * long-running worker, and Settings caches what it read.
     */
    private static function modules(): Modules
    {
        return app(Modules::class);
    }

    public static function secure(Request $request): bool
    {
        return $request->headers->get('x-forwarded-proto') === 'https' || $request->isSecure();
    }

    /**
     * A cookie of the browser read from the raw header (Laravel's cookie bag would try to decrypt it; these are the storefront's).
     *
     * @return string|null The value, or null when the browser did not send it.
     */
    public static function cookie(Request $request, string $name): ?string
    {
        $value = null;
        foreach (explode(';', (string) $request->headers->get('cookie', '')) as $part) {
            [$key, $content] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === $name) {
                $value = $content;
            }
        }

        return $value;
    }

    /**
     * The guest token this browser remembers for an order, or null.
     */
    public static function guestToken(Request $request, string $orderId): ?string
    {
        foreach (self::GUEST_COOKIES as $base) {
            $raw = self::cookie($request, self::secure($request) ? '__Host-'.$base : $base);
            if ($raw === null || strlen($raw) > 1000) {
                continue;
            }
            foreach (array_slice(explode('~', $raw), 0, self::MAX_REMEMBERED) as $part) {
                $pieces = explode('.', $part);
                if (count($pieces) === 2 && $pieces[0] === $orderId && preg_match(self::TOKEN, $pieces[1]) === 1) {
                    return $pieces[1];
                }
            }
        }

        return null;
    }

    /**
     * The order this visitor may act on: the own order of the signed-in customer, or a guest order with a remembered token.
     *
     * @return array{order: WebOrder, user: ?User, customer: ?array{id: string, buyer: Buyer}, guest: bool}|null
     */
    public function orderAccess(Request $request, string $orderId): ?array
    {
        if (preg_match(self::ORDER_ID, $orderId) !== 1) {
            return null;
        }
        $order = WebOrder::query()->with('lines')->find($orderId);
        $user = $this->user($request);
        $customer = $user === null ? null : $this->customer($user);
        if ($order === null) {
            return null;
        }
        if ($customer !== null && $order->customer_id !== null && hash_equals((string) $order->customer_id, $customer['id'])) {
            return ['order' => $order, 'user' => $user, 'customer' => $customer, 'guest' => false];
        }
        $token = self::guestToken($request, $orderId);
        if ($order->customer_id === null && $order->guest_token_hash !== null && $token !== null && hash_equals((string) $order->guest_token_hash, WebOrder::hashToken($token))) {
            return ['order' => $order, 'user' => $user, 'customer' => $customer, 'guest' => true];
        }

        return null;
    }
}
