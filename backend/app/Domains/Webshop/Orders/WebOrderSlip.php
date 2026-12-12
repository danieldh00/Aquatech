<?php

namespace App\Domains\Webshop\Orders;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The customer's own packing slip of a dropshipping order (ADR 0093). `data` holds the encrypted PDF: select it only
 * when the PDF itself is needed.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $web_order_id
 * @property string $name
 * @property int $pages
 * @property int $size
 * @property string $content_hash
 * @property string $data
 * @property CarbonImmutable|null $printed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class WebOrderSlip extends Model
{
    use BelongsToTenant, HasUuids;

    /** The columns without the PDF itself. */
    public const array COLUMNS = ['id', 'web_order_id', 'name', 'pages', 'size', 'printed_at', 'created_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pages' => 'integer',
            'size' => 'integer',
            'printed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
