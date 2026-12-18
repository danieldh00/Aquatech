<?php

namespace App\Domains\Purchasing;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A photo of a purchase order (Melding: TAK-0036): packing slip, CMR or damage. `image` and `thumb` hold the encrypted
 * bytes: read them only when the photo itself is served, never in a list.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $purchase_order_id
 * @property string|null $event_id
 * @property string|null $uploaded_by
 * @property string $kind
 * @property string $caption
 * @property string $mime
 * @property int $width
 * @property int $height
 * @property int $size_bytes
 * @property string $image
 * @property string $thumb
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class PurchaseOrderPhoto extends Model
{
    use BelongsToTenant, HasUuids;

    /** The columns that describe a photo, without its bytes. */
    public const array DESCRIPTION = ['id', 'purchase_order_id', 'event_id', 'uploaded_by', 'kind', 'caption', 'mime', 'width', 'height', 'size_bytes', 'created_at'];

    /** @var list<string> */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'size_bytes' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
