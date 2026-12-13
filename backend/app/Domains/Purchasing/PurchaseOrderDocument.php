<?php

namespace App\Domains\Purchasing;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The supplier PDF of a purchase order or receipt slip (TAK-0021). `data` holds the encrypted PDF: select it only when
 * the PDF itself is needed.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $order_id
 * @property string $name
 * @property int $size
 * @property string $content_hash
 * @property string $data
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class PurchaseOrderDocument extends Model
{
    use BelongsToTenant, HasUuids;

    /** The columns without the PDF itself. */
    public const array COLUMNS = ['id', 'order_id', 'name', 'size', 'created_at'];

    /** @var list<string> */
    protected $fillable = ['order_id', 'name', 'size', 'content_hash', 'data', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['size' => 'integer', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
