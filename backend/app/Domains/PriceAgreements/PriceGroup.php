<?php

namespace App\Domains\PriceAgreements;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A price group of Prijsafspraken (ADR 0150): a named set of discounts or surcharges per category that the
 * administrator manages (Basis, Installateur S, ...). A business customer belongs to at most one group.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property int $sort
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class PriceGroup extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'price_groups';

    /** The group a business sign-up with a valid VAT number lands in. */
    public const string BASIS = 'Basis';

    /** @var list<string> */
    protected $fillable = ['name', 'sort'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
