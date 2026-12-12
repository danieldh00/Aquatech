<?php

namespace App\Domains\Klanten;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A debtor (ADR 0022): the customer of invoices, with a number of its own as in the bookkeeping. Created by
 * DebtorRegistry when an invoice becomes final or a webshop order is paid; the data of the latest invoice update it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property int $number
 * @property string $name
 * @property string|null $contact
 * @property string|null $address
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $vat_number
 * @property string|null $match_key
 * @property string|null $customer_id
 * @property string|null $shop_customer_id
 * @property string $source
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Debtor extends Model
{
    use BelongsToTenant, HasUuids;

    /** Where a debtor came from, with its Dutch label. */
    public const array SOURCES = ['factuur' => 'Factuur', 'webshop' => 'Webshop', 'handmatig' => 'Handmatig'];

    /** First debtor number of an organisation, until the invoice settings have their own start number. */
    public const int FIRST_NUMBER = 1000;

    /** The columns every reader of a debtor needs; never SELECT *. */
    public const array COLUMNS = [
        'id', 'number', 'name', 'contact', 'address', 'email', 'phone', 'vat_number', 'match_key', 'customer_id',
        'shop_customer_id', 'source', 'created_at', 'updated_at',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'contact' => null,
        'address' => null,
        'email' => null,
        'phone' => null,
        'vat_number' => null,
        'match_key' => null,
        'customer_id' => null,
        'shop_customer_id' => null,
        'source' => 'factuur',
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
            'number' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * How a debtor without customer is found again: the e-mail address, else the name (case and double spaces do not
     * matter). Null when both are empty.
     */
    public static function matchKey(?string $email, ?string $name): ?string
    {
        $email = mb_strtolower(trim((string) $email));
        if ($email !== '') {
            return 'e:'.$email;
        }
        $name = mb_strtolower((string) preg_replace('/\s+/u', ' ', trim((string) $name)));

        return $name === '' ? null : 'n:'.mb_substr($name, 0, 200);
    }
}
