<?php

namespace App\Domains\Articles;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Default price factor and rounding of the organisation (one row, seeded by the migration).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $default_factor
 * @property string $rounding_mode
 * @property string $rounding_direction
 */
final class PriceSettings extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'price_settings';

    /** @var list<string> */
    protected $fillable = ['default_factor', 'rounding_mode', 'rounding_direction'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['default_factor' => 'decimal:4'];
    }

    /** The row of this organisation; created when it is missing (an organisation added after the migration). */
    public static function current(): self
    {
        return self::query()->firstOrCreate([], ['rounding_mode' => PriceRounding::DEFAULT_MODE, 'rounding_direction' => PriceRounding::DEFAULT_DIRECTION]);
    }
}
