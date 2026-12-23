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

    /** A group whose name starts with this word (Groothandel, Groothandel 15%) makes its customers wholesale customers. */
    public const string WHOLESALE_PREFIX = 'Groothandel';

    /** @var list<string> */
    protected $fillable = ['name', 'sort'];

    /** Whether a customer in this group is a wholesale customer (the /groothandel/ window of the shop). */
    public static function isWholesaleGroup(?string $groupId): bool
    {
        if ($groupId === null) {
            return false;
        }
        $name = self::query()->whereKey($groupId)->value('name');

        return is_string($name) && self::isWholesaleName($name);
    }

    /** Whether a group with this name is a wholesale group. */
    public static function isWholesaleName(string $name): bool
    {
        return str_starts_with(mb_strtolower($name), mb_strtolower(self::WHOLESALE_PREFIX));
    }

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
