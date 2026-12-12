<?php

namespace App\Domains\Articles;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A kind of article, optionally under a brand (table sub_groups): the part after the brand in a speaking code.
 * The code never changes once issued.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $main_group_id
 * @property string $code
 * @property string $name
 * @property int $sort
 * @property CarbonImmutable|null $archived_at
 * @property-read Brand|null $brand
 */
final class Kind extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'sub_groups';

    /** @var list<string> */
    protected $fillable = ['code', 'name', 'sort'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort' => 'integer', 'archived_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'main_group_id');
    }
}
