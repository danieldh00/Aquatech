<?php

namespace App\Domains\Stock;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A warehouse location code (40C-3, 20C-1) with its place in the walking route (Melding: TAK-0049).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $code
 * @property int $position
 */
final class WarehouseLocation extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'stock_locations';

    /** @var list<string> */
    protected $fillable = ['code', 'position'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['position' => 'integer'];
    }
}
