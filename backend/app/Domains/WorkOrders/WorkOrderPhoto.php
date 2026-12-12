<?php

namespace App\Domains\WorkOrders;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A photo of a work order (ADR 0081). `image` and `thumb` hold the encrypted bytes: read them only when the photo
 * itself is served, never in a list.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $work_order_id
 * @property string|null $uploaded_by
 * @property string $kind
 * @property string $caption
 * @property bool $customer_visible
 * @property string $mime
 * @property int $width
 * @property int $height
 * @property int $size_bytes
 * @property CarbonImmutable|null $taken_at
 * @property string $image
 * @property string $thumb
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class WorkOrderPhoto extends Model
{
    use BelongsToTenant, HasUuids;

    /** The columns that describe a photo, without its bytes. */
    public const array DESCRIPTION = ['id', 'work_order_id', 'uploaded_by', 'kind', 'caption', 'customer_visible', 'mime', 'width', 'height', 'size_bytes', 'taken_at', 'created_at'];

    /** @var list<string> */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'customer_visible' => 'boolean',
            'width' => 'integer',
            'height' => 'integer',
            'size_bytes' => 'integer',
            'taken_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
