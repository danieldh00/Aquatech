<?php

namespace App\Domains\Articles;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A brand: the first part of a speaking article code (table main_groups). The code never changes once issued.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $code
 * @property string $name
 * @property int $sort
 * @property CarbonImmutable|null $archived_at
 */
final class Brand extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'main_groups';

    /** @var list<string> */
    protected $fillable = ['code', 'name', 'sort'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort' => 'integer', 'archived_at' => 'immutable_datetime'];
    }
}
