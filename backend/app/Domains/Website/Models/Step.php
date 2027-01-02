<?php

namespace App\Domains\Website\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $id
 * @property CarbonInterface|null $deleted_at
 * @property int $number
 * @property string $title
 * @property string|null $description
 */
#[Unguarded]
final class Step extends Model
{
    use BelongsToTenant, HasUuids, SoftDeletes;

    protected $table = 'site_steps';
}
