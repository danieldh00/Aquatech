<?php

namespace App\Domains\Purchasing;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An applied price list of a supplier, with the column choice that the next list of that supplier starts from.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $supplier_id
 * @property string $file_name
 * @property array<string, string> $mapping
 * @property string|null $discount_pct
 * @property int $changed
 * @property int $added
 * @property int $skipped
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 */
final class SupplierPriceList extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['supplier_id', 'file_name', 'mapping', 'discount_pct', 'changed', 'added', 'skipped', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mapping' => 'array',
            'discount_pct' => 'decimal:2',
            'changed' => 'integer',
            'added' => 'integer',
            'skipped' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
