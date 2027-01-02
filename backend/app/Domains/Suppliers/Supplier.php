<?php

namespace App\Domains\Suppliers;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A supplier of articles (ADR 0023). Amounts in whole cents. The price factor is only changed through the price
 * settings of the domain Articles (SupplierDirectory::setFactors).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $code
 * @property string $contact_name
 * @property string $email
 * @property string $order_email
 * @property string $phone
 * @property string $website
 * @property string $address
 * @property string $postal_code
 * @property string $city
 * @property string $country
 * @property string|null $language
 * @property string $customer_no
 * @property string $vat_no
 * @property string|null $vat_status
 * @property CarbonImmutable|null $vat_checked_at
 * @property string|null $vat_name
 * @property string $chamber_no
 * @property string $iban
 * @property int|null $payment_days
 * @property int|null $min_order_amount_cents
 * @property int|null $franco_amount_cents
 * @property string|null $default_discount_pct
 * @property string|null $price_factor
 * @property string $pickup_address
 * @property string $bank
 * @property string $bic
 * @property string $creditor_no
 * @property string $currency
 * @property bool $prepayment
 * @property string|null $deposit_pct
 * @property int|null $production_days
 * @property int|null $transport_days
 * @property string $incoterm
 * @property string $discount_note
 * @property string $notes
 * @property string|null $delivery_location_id
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Supplier extends Model
{
    use BelongsToTenant, HasUuids;

    /** The fields a user may fill through the API. */
    public const array FIELDS = [
        'name', 'code', 'contact_name', 'email', 'order_email', 'phone', 'website', 'address', 'postal_code', 'city',
        'country', 'customer_no', 'vat_no', 'chamber_no', 'iban', 'payment_days', 'min_order_amount_cents',
        'franco_amount_cents', 'default_discount_pct', 'notes', 'language', 'pickup_address', 'bank', 'bic', 'creditor_no', 'currency',
        'prepayment', 'deposit_pct', 'production_days', 'transport_days', 'incoterm', 'discount_note',
    ];

    /** The languages of a purchase order (Dutch, English, German). */
    public const array LANGUAGES = ['nl', 'en', 'de'];

    /** The delivery terms (Incoterms) a supplier can have; empty = none. */
    public const array INCOTERMS = ['EXW', 'FCA', 'FOB', 'CIF', 'DAP', 'DDP'];

    /** @var list<string> */
    protected $fillable = [...self::FIELDS, 'delivery_location_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payment_days' => 'integer',
            'min_order_amount_cents' => 'integer',
            'franco_amount_cents' => 'integer',
            'default_discount_pct' => 'decimal:2',
            'deposit_pct' => 'decimal:2',
            'prepayment' => 'boolean',
            'production_days' => 'integer',
            'transport_days' => 'integer',
            'price_factor' => 'decimal:4',
            'vat_checked_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<SupplierContact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(SupplierContact::class)->orderBy('sort')->orderBy('name');
    }
}
