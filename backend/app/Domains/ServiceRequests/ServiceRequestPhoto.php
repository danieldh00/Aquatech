<?php

namespace App\Domains\ServiceRequests;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A photo of a melding (ADR 0090). `image` and `thumb` hold the encrypted bytes: read them only when the photo itself
 * is served, never in a list.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $request_id
 * @property string $mime
 * @property int $width
 * @property int $height
 * @property int $size_bytes
 * @property string $image
 * @property string $thumb
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ServiceRequestPhoto extends Model
{
    use BelongsToTenant, HasUuids;

    /** The columns that describe a photo, without its bytes. */
    public const array DESCRIPTION = ['id', 'request_id', 'mime', 'width', 'height', 'size_bytes', 'created_at'];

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
