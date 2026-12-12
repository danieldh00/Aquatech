<?php

namespace App\Domains\Articles;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A unit to choose for an article (st, m, rol, ...). The article stores the name.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 */
final class Unit extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'item_units';

    /** @var list<string> */
    protected $fillable = ['name'];
}
