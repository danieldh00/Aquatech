<?php

namespace App\Domains\Webshop\Content;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A picture uploaded for the webshop content (ADR 0138); `data` is encrypted with the app key.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $mime
 * @property int $width
 * @property int $height
 * @property int $size_bytes
 * @property string $data
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ShopImage extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'shop_images';

    /** The columns of a list, without the picture itself. */
    public const array DESCRIPTION = ['id', 'name', 'mime', 'width', 'height', 'size_bytes', 'created_at'];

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
