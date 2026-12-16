<?php

namespace App\Domains\Webshop\Orders;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A sales order saved as a concept (TAK-0040): the form of Nieuwe bestelling as the employee left it. No number, no
 * stock reservation; not an order until it is confirmed.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $created_by
 * @property string|null $customer_id
 * @property string $source
 * @property string $title
 * @property array<string, mixed> $data
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class OrderDraft extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'order_drafts';

    /** Longest form (as JSON) that is kept; a form is a customer, a few details and at most a hundred lines. */
    public const int MAX_BYTES = 60000;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
