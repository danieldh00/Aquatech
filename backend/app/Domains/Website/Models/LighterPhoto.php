<?php

namespace App\Domains\Website\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A photo that was too heavy, with the lighter WebP that pages show in its place. See LighterPhotos.
 *
 * @property string $id
 * @property string $heavy The original, path inside /storage/
 * @property string $lighter
 */
#[Unguarded]
final class LighterPhoto extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'site_lighter_photos';
}
