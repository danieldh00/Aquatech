<?php

namespace App\Domains\Webshop\Refunds;

use App\Domains\Settings\Settings;
use App\Domains\Webshop\Orders\MollieGateway;
use App\Domains\Webshop\Orders\SettingsPayments;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Mollie refunds API v2 with the key from the settings (the same `mollieApiKey` as payments, read per call). The
 * address is fixed; only a well-formed payment id goes into it. The reference travels as metadata and as
 * Idempotency-Key, so a retried request never refunds twice.
 */
final class MollieRefunds implements RefundGateway
{
    private const int TIMEOUT_SECONDS = 10;

    public function __construct(private readonly Settings $settings) {}

    public function available(): bool
    {
        return $this->key() !== '';
    }

    public function create(string $paymentId, int $amountCents, string $description, string $reference): ProviderRefund
    {
        $response = $this->send(fn (PendingRequest $http) => $http->withHeaders(['Idempotency-Key' => $reference])->post($this->url($paymentId), [
            'amount' => ['currency' => 'EUR', 'value' => MollieGateway::amount($amountCents)],
            'description' => mb_substr($description, 0, 140),
            'metadata' => ['refund_id' => $reference],
        ]));
        if (! $response->successful()) {
            // 4xx (except too many requests) will not change on a retry: not enough balance, already refunded, ...
            $permanent = $response->clientError() && $response->status() !== 429;
            $detail = $response->json('detail');

            throw new RefundError(is_string($detail) ? mb_substr($detail, 0, 180) : 'Mollie: HTTP '.$response->status(), $permanent);
        }

        return $this->read($response->json()) ?? throw new RefundError('Unexpected answer from Mollie.');
    }

    public function find(string $paymentId, string $reference): ?ProviderRefund
    {
        $response = $this->send(fn (PendingRequest $http) => $http->get($this->url($paymentId), ['limit' => 250]));
        if ($response->status() === 404) {
            return null;
        }
        if (! $response->successful()) {
            throw new RefundError('Mollie: HTTP '.$response->status());
        }
        $refunds = $response->json('_embedded.refunds');
        foreach (is_array($refunds) ? $refunds : [] as $refund) {
            if (is_array($refund) && data_get($refund, 'metadata.refund_id') === $reference) {
                return $this->read($refund);
            }
        }

        return null;
    }

    private function key(): string
    {
        return $this->settings->string(SettingsPayments::KEY_SETTING);
    }

    /**
     * @throws RefundError
     */
    private function url(string $paymentId): string
    {
        if (preg_match('/^tr_[A-Za-z0-9]{4,30}$/', $paymentId) !== 1) {
            throw new RefundError('Unknown payment.', true);
        }

        return MollieGateway::URL.'/'.$paymentId.'/refunds';
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     *
     * @throws RefundError
     */
    private function send(callable $call): Response
    {
        $key = $this->key();
        if ($key === '') {
            throw new RefundError('No Mollie key configured.');
        }
        try {
            return $call(Http::withToken($key)->acceptJson()->timeout(self::TIMEOUT_SECONDS));
        } catch (ConnectionException $error) {
            throw new RefundError('Mollie unreachable.', false, $error);
        }
    }

    private function read(mixed $refund): ?ProviderRefund
    {
        if (! is_array($refund) || ! is_string($refund['id'] ?? null) || ! is_string($refund['status'] ?? null)) {
            return null;
        }
        $amount = data_get($refund, 'amount.currency') === 'EUR' ? MollieGateway::cents(data_get($refund, 'amount.value')) : -1;

        return new ProviderRefund($refund['id'], $refund['status'], $amount);
    }
}
