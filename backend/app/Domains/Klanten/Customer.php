<?php

namespace App\Domains\Klanten;

use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer of the organisation (ADR 0022): an address-book entry for quotes, work orders and invoices. A customer
 * who may sign in has a linked account (user_id, a user with a role of the kind klant).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string|null $company_name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $address
 * @property string $customer_group
 * @property string|null $kvk_number
 * @property string|null $vat_number
 * @property string|null $vat_status
 * @property CarbonImmutable|null $vat_checked_at
 * @property string|null $vat_name
 * @property CarbonImmutable|null $business_requested_at
 * @property bool $wholesale
 * @property int $wholesale_discount_bp
 * @property string|null $price_group_id
 * @property string $quote_kind the kind a new quote starts with: `handel` or `installatie`
 * @property int|null $payment_days
 * @property string $document_language
 * @property bool $reminders_off
 * @property bool $auto_invoice
 * @property string|null $user_id
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $anonymized_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $account
 */
final class Customer extends Model
{
    use BelongsToTenant, HasUuids;

    public const string PRIVATE = 'particulier';

    public const string BUSINESS = 'zakelijk';

    public const array GROUPS = [self::PRIVATE, self::BUSINESS];

    public const array LANGUAGES = ['nl', 'en'];

    /** The kind of quote a new quote of this customer starts with (ADR 0172). */
    public const array QUOTE_KINDS = ['handel', 'installatie'];

    /** Highest fixed wholesale discount: 50,00%. */
    public const int MAX_WHOLESALE_DISCOUNT_BP = 5000;

    /** The columns every reader of a customer needs; never SELECT *. */
    public const array COLUMNS = [
        'id', 'name', 'company_name', 'email', 'phone', 'address', 'customer_group', 'kvk_number', 'vat_number', 'vat_status',
        'vat_checked_at', 'vat_name', 'business_requested_at', 'wholesale', 'wholesale_discount_bp', 'price_group_id', 'quote_kind', 'payment_days',
        'document_language', 'reminders_off', 'auto_invoice', 'user_id', 'archived_at', 'anonymized_at', 'created_at', 'updated_at',
    ];

    /** Columns of the linked account that the customer card and the invitation mail need. */
    private const array ACCOUNT_COLUMNS = ['users.id', 'users.name', 'users.email', 'users.phone', 'users.disabled_at', 'users.must_change_password', 'users.two_factor_confirmed_at', 'users.created_at'];

    /**
     * Defaults so a freshly created model has these columns loaded (strict mode forbids missing attributes).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'company_name' => null,
        'email' => null,
        'phone' => null,
        'address' => null,
        'customer_group' => self::PRIVATE,
        'kvk_number' => null,
        'vat_number' => null,
        'vat_status' => null,
        'vat_checked_at' => null,
        'vat_name' => null,
        'business_requested_at' => null,
        'wholesale' => false,
        'wholesale_discount_bp' => 0,
        'quote_kind' => 'handel',
        'payment_days' => null,
        'document_language' => 'nl',
        'reminders_off' => false,
        'auto_invoice' => true,
        'user_id' => null,
        'archived_at' => null,
        'anonymized_at' => null,
    ];

    /**
     * Route model binding without SELECT *: only the known columns, within the organisation (global scope).
     *
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        return is_string($value) ? self::query()->select(self::COLUMNS)->whereKey($value)->first() : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'vat_checked_at' => 'immutable_datetime',
            'business_requested_at' => 'immutable_datetime',
            'wholesale' => 'boolean',
            'wholesale_discount_bp' => 'integer',
            'payment_days' => 'integer',
            'reminders_off' => 'boolean',
            'auto_invoice' => 'boolean',
            'archived_at' => 'immutable_datetime',
            'anonymized_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * The sign-in account of this customer, if any.
     *
     * @return BelongsTo<User, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->select(self::ACCOUNT_COLUMNS);
    }

    public function isBusiness(): bool
    {
        return $this->customer_group === self::BUSINESS;
    }

    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
