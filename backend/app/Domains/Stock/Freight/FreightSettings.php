<?php

namespace App\Domains\Stock\Freight;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The freight setting of the organisation (one row): default percentage in basis points and the freight units with
 * their loading metres (ADR 0120). Read and written through FreightSetup.
 *
 * @property string $id
 * @property string $tenant_id
 * @property int $default_pct_bp
 * @property list<array{key: string, label: string, ldm: string}> $units
 */
final class FreightSettings extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'freight_settings';

    /** @var list<string> */
    protected $fillable = ['default_pct_bp', 'units'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['default_pct_bp' => 'integer', 'units' => 'array'];
    }
}
