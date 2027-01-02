<?php

namespace App\Domains\Website\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $id
 * @property CarbonInterface|null $deleted_at
 * @property string|null $meta_description
 * @property string|null $meta_keywords
 * @property string|null $meta_author
 * @property string $title
 * @property string $slug
 * @property string|null $author
 * @property string|null $intro
 * @property string|null $place
 * @property string|null $text1
 * @property string|null $text2
 * @property string|null $text3
 * @property string|null $text4
 * @property string|null $text5
 * @property string|null $text6
 * @property string|null $image
 */
#[Unguarded]
final class Project extends Model
{
    use BelongsToTenant, HasUuids, SoftDeletes;

    protected $table = 'site_projects';

    /** @return HasMany<ProjectPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(ProjectPhoto::class)->orderBy('id');
    }
}
