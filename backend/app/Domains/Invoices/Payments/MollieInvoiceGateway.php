<?php

namespace App\Domains\Invoices\Payments;

use App\Domains\Settings\Settings;
use App\Domains\Webshop\Orders\MollieGateway;
use App\Domains\Webshop\Orders\PaymentProviderError;
use App\Domains\Webshop\Orders\SettingsPayments;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Mollie payments API v2 for invoices (fixed address, never input of a user). The key is the one of the webshop,
 * read per call so a changed setting counts at once. The invoice id travels in the metadata, so a payment can always
 * be matched to its invoice.
 */
final class MollieInvoiceGateway implements InvoicePaymentGateway
{
    private const int TIMEOUT_SECONDS = 10;

    public function __construct(private readonly Settings $settings) {}

    public function available(): bool
    {
        return $this->key() !== '';
    }

    public function create(string $invoiceId, string $number, int $amountCents, string $redirectUrl, string $webhookUrl, string $idempotencyKey): ProviderInvoicePayment
    {
        $body = [
            'amount' => ['currency' => 'EUR', 'value' => MollieGateway::amount($amountCents)],
            'description' => 'Factuur '.$number,
            'redirectUrl' => $redirectUrl,
            'webhookUrl' => $webhookUrl,
            'metadata' => ['invoice_id' => $invoiceId, 'number' => $number],
        ];
        $response = $this->call(fn (PendingRequest $http): Response => $http->withHeaders(['Idempotency-Key' => $idempotencyKey])->post(MollieGateway::URL, $body));
        if (! $response->successful()) {
            throw new PaymentProviderError('Mollie refused the payment: HTTP '.$response->status());
        }

        return self::read($response->json()) ?? throw new PaymentProviderError('Unexpected answer from Mollie.');
    }

    public function fetch(string $providerId): ?ProviderInvoicePayment
    {
        if (! self::validId($providerId)) {
            return null;
        }
        $response = $this->call(fn (PendingRequest $http): Response => $http->get(MollieGateway::URL.'/'.$providerId));
        if ($response->status() === 404) {
            return null;
        }
        if (! $response->successful()) {
            throw new PaymentProviderError('Mollie refused the request: HTTP '.$response->status());
        }

        return self::read($response->json());
    }

    public function cancel(string $providerId): void
    {
        if (! self::validId($providerId)) {
            throw new PaymentProviderError('Not a payment id.');
        }
        $response = $this->call(fn (PendingRequest $http): Response => $http->delete(MollieGateway::URL.'/'.$providerId));
        if (! $response->successful()) {
            throw new PaymentProviderError('Mollie refused to cancel: HTTP '.$response->status());
        }
    }

    public static function validId(string $providerId): bool
    {
        return preg_match('/^tr_[A-Za-z0-9]{4,30}$/', $providerId) === 1;
    }

    /**
     * @param  callable(PendingRequest): Response  $request
     *
     * @throws PaymentProviderError
     */
    private function call(callable $request): Response
    {
        $key = $this->key();
        if ($key === '') {
            throw new PaymentProviderError('No Mollie key configured.');
        }
        try {
            return $request(Http::withToken($key)->acceptJson()->timeout(self::TIMEOUT_SECONDS));
        } catch (ConnectionException $error) {
            throw new PaymentProviderError('Mollie unreachable.', 0, $error);
        }
    }

    private function key(): string
    {
        return $this->settings->string(SettingsPayments::KEY_SETTING);
    }

    private static function read(mixed $payment): ?ProviderInvoicePayment
    {
        if (! is_array($payment) || ! is_string($payment['id'] ?? null) || ! is_string($payment['status'] ?? null)) {
            return null;
        }
        $amount = data_get($payment, 'amount.currency') === 'EUR' ? MollieGateway::cents(data_get($payment, 'amount.value')) : -1;
        $checkout = data_get($payment, '_links.checkout.href');
        // The old app wrote invoiceId; payments still open at cutover carry that spelling.
        $invoiceId = data_get($payment, 'metadata.invoice_id') ?? data_get($payment, 'metadata.invoiceId');
        $method = $payment['method'] ?? null;
        $mode = $payment['mode'] ?? null;
        $paidAt = $payment['paidAt'] ?? null;

        return new ProviderInvoicePayment(
            $payment['id'],
            $payment['status'],
            $amount,
            is_string($checkout) && str_starts_with($checkout, 'https://') ? $checkout : null,
            is_string($invoiceId) ? $invoiceId : null,
            is_string($method) ? mb_substr($method, 0, 40) : null,
            is_string($mode) ? mb_substr($mode, 0, 10) : null,
            is_string($paidAt) ? $paidAt : null,
        );
    }
}
