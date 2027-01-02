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
 * @property string|null $intro
 * @property string|null $text1
 * @property string|null $text2
 * @property string|null $text3
 * @property string|null $text4
 * @property string|null $text5
 * @property string|null $text6
 * @property string|null $image
 * @property string|null $image2
 * @property string|null $image3
 * @property string|null $image4
 */
#[Unguarded]
final class Service extends Model
{
    use BelongsToTenant, HasUuids, SoftDeletes;

    protected $table = 'site_services';

    /** @return HasMany<ServicePhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(ServicePhoto::class)->orderBy('id');
    }
}
