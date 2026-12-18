<?php

namespace Tests\Support;

use App\Domains\Klanten\Customer;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Shop API headers with a shop session of a customer's account. A customer price, a customer order and the customer's own
 * orders need that session; the shop client token alone no longer names a customer (Melding: TAK-0203).
 */
final class ShopCustomerSession
{
    /**
     * The given headers plus a new shop session of the customer's account; the account is made when the customer has none.
     *
     * @param  array<string, string>  $headers  The shop API headers (shop client token).
     * @return array<string, string>
     */
    public static function headers(array $headers, string $customerId): array
    {
        $customer = Customer::query()->findOrFail($customerId);
        if ($customer->user_id === null) {
            $user = User::factory()->create(['email' => 'klant-'.Str::lower(Str::random(10)).'@example.test']);
            $customer->forceFill(['user_id' => $user->id])->save();
        }
        $user = User::query()->findOrFail($customer->user_id);

        return [...$headers, ShopSessions::HEADER => app(ShopSessions::class)->start($user)];
    }

    /**
     * The given headers, with a shop session of the body's `customer_id` when it names one (a guest body stays as it is).
     *
     * @param  array<string, string>  $headers  The shop API headers (shop client token).
     * @param  array<array-key, mixed>  $body  The order or price body.
     * @return array<string, string>
     */
    public static function forBody(array $headers, array $body): array
    {
        $customerId = $body['customer_id'] ?? null;

        return is_string($customerId) ? self::headers($headers, $customerId) : $headers;
    }
}
