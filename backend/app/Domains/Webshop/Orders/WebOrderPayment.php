<?php

namespace App\Domains\Webshop\Orders;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One online payment attempt of a webshop order at the provider (ADR 0046).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $web_order_id
 * @property string $provider_id
 * @property string $status
 * @property int $amount_cents
 * @property string|null $checkout_url
 */
final class WebOrderPayment extends Model
{
    use BelongsToTenant, HasUuids;

    public const array COLUMNS = ['id', 'web_order_id', 'provider_id', 'status', 'amount_cents', 'checkout_url'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount_cents' => 'integer'];
    }
}
