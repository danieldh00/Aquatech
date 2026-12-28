<?php

namespace Tests\Support;

use App\Domains\Webshop\Orders\PaymentGateway;
use App\Domains\Webshop\Orders\PaymentProviderError;
use App\Domains\Webshop\Orders\ProviderPayment;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderPayment;
use Closure;

/**
 * The one fake payment provider of the tests (Melding: TAK-0547). Without settings it does what a provider does: it gives a
 * payment page and later reports the payment as it was made. A test sets another status, amount or currency, for every
 * payment or for one.
 */
final class FakePayments implements PaymentGateway
{
    /** The status of every payment without its own answer; null: as it stands in web_order_payments. */
    public ?string $status = null;

    /** The provider does not answer. */
    public bool $down = false;

    /** Runs while the provider is asked: what somebody else does at that moment. */
    public ?Closure $whileAsked = null;

    /** How many payments were made, and how often the provider was asked about one. */
    public int $made = 0;

    public int $asked = 0;

    /** @var array<string, array{status: string, amount_cents: ?int, currency: string, order_id: ?string}> */
    private array $answers = [];

    /** Puts a new fake provider in the place of Mollie. */
    public static function use(): self
    {
        $payments = new self;
        app()->instance(PaymentGateway::class, $payments);

        return $payments;
    }

    /**
     * What the provider says about one payment.
     *
     * @param  int|null  $amountCents  null: the amount that was asked
     * @param  string|null  $orderId  null: the order the payment was made for
     */
    public function answer(string $providerId, string $status, ?int $amountCents = null, string $currency = 'EUR', ?string $orderId = null): void
    {
        $this->answers[$providerId] = ['status' => $status, 'amount_cents' => $amountCents, 'currency' => $currency, 'order_id' => $orderId];
    }

    public function available(): bool
    {
        return true;
    }

    public function create(WebOrder $order, string $redirectUrl, string $webhookUrl): ProviderPayment
    {
        if ($this->down) {
            throw new PaymentProviderError('The provider is down.');
        }
        $this->made++;

        return new ProviderPayment('tr_'.$this->made, 'open', $order->total_incl_cents, 'https://www.mollie.com/checkout/'.$this->made, $order->id);
    }

    public function fetch(string $providerId): ?ProviderPayment
    {
        $this->asked++;
        if ($this->down) {
            throw new PaymentProviderError('The provider is down.');
        }
        if ($this->whileAsked !== null) {
            ($this->whileAsked)();
        }
        $made = WebOrderPayment::query()->where('provider_id', $providerId)->first();
        if ($made === null) {
            return null;
        }
        $answer = $this->answers[$providerId] ?? ['status' => $this->status ?? $made->status, 'amount_cents' => null, 'currency' => 'EUR', 'order_id' => null];
        // As MollieGateway: an amount in another currency is never the amount that was asked.
        $amount = $answer['currency'] === 'EUR' ? $answer['amount_cents'] ?? $made->amount_cents : -1;

        return new ProviderPayment($providerId, $answer['status'], $amount, null, $answer['order_id'] ?? $made->web_order_id);
    }
}
