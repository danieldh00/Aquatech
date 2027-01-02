<?php

namespace App\Domains\Website\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $id
 * @property CarbonInterface|null $deleted_at
 * @property string $service_id
 * @property string $image
 */
#[Unguarded]
final class ServicePhoto extends Model
{
    use BelongsToTenant, HasUuids, SoftDeletes;

    protected $table = 'site_service_photos';

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * What the photo belongs to, also when that is in the archive.
     *
     * @return BelongsTo<Service, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'service_id')->withTrashed();
    }
}
