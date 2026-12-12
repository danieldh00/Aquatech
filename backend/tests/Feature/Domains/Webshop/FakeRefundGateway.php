<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\Refunds\ProviderRefund;
use App\Domains\Webshop\Refunds\RefundError;
use App\Domains\Webshop\Refunds\RefundGateway;

/**
 * A refund provider for tests: remembers the refunds it made per reference, can fail the next calls.
 */
final class FakeRefundGateway implements RefundGateway
{
    /** @var array<string, ProviderRefund> reference => refund */
    public array $made = [];

    public int $creates = 0;

    /** Fail the next create: null = no, false = try again later, true = for good. */
    public ?bool $failNext = null;

    public string $status = 'pending';

    public function available(): bool
    {
        return true;
    }

    public function create(string $paymentId, int $amountCents, string $description, string $reference): ProviderRefund
    {
        if ($this->failNext !== null) {
            $permanent = $this->failNext;
            $this->failNext = null;

            throw new RefundError('Refused by the fake.', $permanent);
        }
        $this->creates++;

        return $this->made[$reference] = new ProviderRefund('re_'.$this->creates.'abcd', $this->status, $amountCents);
    }

    public function find(string $paymentId, string $reference): ?ProviderRefund
    {
        $made = $this->made[$reference] ?? null;

        return $made === null ? null : new ProviderRefund($made->id, $this->status, $made->amountCents);
    }
}
