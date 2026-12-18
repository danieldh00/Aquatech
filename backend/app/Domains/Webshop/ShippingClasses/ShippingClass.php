<?php

namespace App\Domains\Webshop\ShippingClasses;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A shipping class of the webshop (Melding: TAK-0080, ADR 0152): a rate excl. VAT, a free-shipping threshold per
 * customer type (null = never free), pickup only, and the rule for the Wadden Islands. `sort` is the weight: the
 * highest class in a cart sets rate and threshold. Optional limits (max weight, girth, length) drive the automatic class (TAK-0153).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property int $sort
 * @property int $rate_cents
 * @property int|null $free_private_cents
 * @property int|null $free_business_cents
 * @property int|null $free_wholesale_cents
 * @property bool $pickup_only
 * @property string $island_rule
 * @property int $island_surcharge_cents
 * @property int|null $max_weight_grams
 * @property int|null $max_girth_mm
 * @property int|null $max_length_mm
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ShippingClass extends Model
{
    use BelongsToTenant, HasUuids;

    /** Island rules: delivery as normal, with a surcharge, or not possible. */
    public const string ISLAND_NORMAL = 'normaal';

    public const string ISLAND_SURCHARGE = 'toeslag';

    public const string ISLAND_NONE = 'niet';

    public const array ISLAND_RULES = [self::ISLAND_NORMAL, self::ISLAND_SURCHARGE, self::ISLAND_NONE];

    protected $table = 'shipping_classes';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'rate_cents' => 'integer',
            'free_private_cents' => 'integer',
            'free_business_cents' => 'integer',
            'free_wholesale_cents' => 'integer',
            'pickup_only' => 'boolean',
            'island_surcharge_cents' => 'integer',
            'max_weight_grams' => 'integer',
            'max_girth_mm' => 'integer',
            'max_length_mm' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
