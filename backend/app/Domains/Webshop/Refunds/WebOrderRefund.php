<?php

namespace App\Domains\Webshop\Refunds;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A refund of (part of) an online payment of a webshop order (ADR 0058).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $web_order_id
 * @property string|null $web_return_id
 * @property string|null $uncounted_reason why the payment never counted for the order; null = it did count
 * @property string $provider_payment_id
 * @property string|null $provider_refund_id
 * @property int $amount_cents
 * @property string $status
 * @property string $note
 * @property string|null $error
 * @property int $attempts
 * @property string|null $requested_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class WebOrderRefund extends Model
{
    use BelongsToTenant, HasUuids;

    /** Written, not yet accepted by the provider (the queue job sends it). */
    public const string REQUESTED = 'aangevraagd';

    /** Accepted by the provider, money not yet on its way. */
    public const string PROCESSING = 'bezig';

    public const string REFUNDED = 'terugbetaald';

    public const string FAILED = 'mislukt';

    /** Statuses that hold (part of) a payment: everything except failed. */
    public const array HOLDING = [self::REQUESTED, self::PROCESSING, self::REFUNDED];

    /** After this many failed attempts to reach the provider a refund is failed and needs staff. */
    public const int MAX_ATTEMPTS = 5;

    public const array COLUMNS = [
        'id', 'web_order_id', 'web_return_id', 'provider_payment_id', 'provider_refund_id', 'amount_cents', 'status', 'note',
        'error', 'attempts', 'created_at', 'updated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'attempts' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return [
            'id' => $this->id,
            'return_id' => $this->web_return_id,
            'amount_cents' => $this->amount_cents,
            'status' => $this->status,
            'note' => $this->note,
            'error' => $this->error,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
