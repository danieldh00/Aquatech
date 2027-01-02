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
 * @property string $project_id
 * @property string $image
 * @property string|null $text
 */
#[Unguarded]
final class ProjectPhoto extends Model
{
    use BelongsToTenant, HasUuids, SoftDeletes;

    protected $table = 'site_project_photos';

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * What the photo belongs to, also when that is in the archive.
     *
     * @return BelongsTo<Project, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id')->withTrashed();
    }
}
