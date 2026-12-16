<?php

namespace App\Domains\Webshop\Orders;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Mollie payments API v2 (fixed address, never input of a user). Amounts go as "12.34" EUR; the order id travels in
 * the metadata so a payment can always be matched to its order.
 */
final class MollieGateway implements PaymentGateway
{
    public const string URL = 'https://api.mollie.com/v2/payments';

    private const int TIMEOUT_SECONDS = 10;

    public function __construct(#[\SensitiveParameter] private readonly string $apiKey) {}

    public function available(): bool
    {
        return $this->apiKey !== '';
    }

    public function create(WebOrder $order, string $redirectUrl, string $webhookUrl): ProviderPayment
    {
        $body = [
            'amount' => ['currency' => 'EUR', 'value' => self::amount($order->total_incl_cents)],
            'description' => 'Bestelling '.$order->number,
            'redirectUrl' => $redirectUrl,
            'webhookUrl' => $webhookUrl,
            'metadata' => ['order_id' => $order->id],
        ];

        try {
            $response = Http::withToken($this->apiKey)->acceptJson()->timeout(self::TIMEOUT_SECONDS)->post(self::URL, $body);
        } catch (ConnectionException $error) {
            throw new PaymentProviderError('Mollie unreachable.', 0, $error);
        }
        if (! $response->successful()) {
            throw new PaymentProviderError('Mollie refused the payment: HTTP '.$response->status());
        }

        return $this->read($response->json()) ?? throw new PaymentProviderError('Unexpected answer from Mollie.');
    }

    public function fetch(string $providerId): ?ProviderPayment
    {
        if (preg_match('/^tr_[A-Za-z0-9]{4,30}$/', $providerId) !== 1) {
            return null;
        }

        try {
            $response = Http::withToken($this->apiKey)->acceptJson()->timeout(self::TIMEOUT_SECONDS)->get(self::URL.'/'.$providerId);
        } catch (ConnectionException $error) {
            throw new PaymentProviderError('Mollie unreachable.', 0, $error);
        }
        if ($response->status() === 404) {
            return null;
        }
        if (! $response->successful()) {
            throw new PaymentProviderError('Mollie refused the request: HTTP '.$response->status());
        }

        return $this->read($response->json());
    }

    /**
     * Cents as the amount string of Mollie: 1234 is "12.34".
     */
    public static function amount(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    /**
     * Back to cents, only for a well-formed "12.34"; anything else is -1 (never equal to an order total).
     */
    public static function cents(mixed $value): int
    {
        if (! is_string($value) || preg_match('/^(\d{1,9})\.(\d{2})$/', $value, $parts) !== 1) {
            return -1;
        }

        return (int) $parts[1] * 100 + (int) $parts[2];
    }

    private function read(mixed $payment): ?ProviderPayment
    {
        if (! is_array($payment) || ! is_string($payment['id'] ?? null) || ! is_string($payment['status'] ?? null)) {
            return null;
        }
        $amount = data_get($payment, 'amount.currency') === 'EUR' ? self::cents(data_get($payment, 'amount.value')) : -1;
        $checkout = data_get($payment, '_links.checkout.href');
        // The old app wrote orderId; payments still open at cutover carry that spelling.
        $orderId = data_get($payment, 'metadata.order_id') ?? data_get($payment, 'metadata.orderId');

        return new ProviderPayment(
            $payment['id'],
            $payment['status'],
            $amount,
            is_string($checkout) && str_starts_with($checkout, 'https://') ? $checkout : null,
            is_string($orderId) ? $orderId : null,
        );
    }
}
