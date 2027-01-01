<?php

namespace App\Domains\Purchasing\DeliveryLocations;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A place of our own where suppliers deliver (Melding: TAK-0651), such as the workshop or the storage. Every location
 * counts as our own warehouse. `extra_work_days`: how many working days later the goods reach the customer.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $street
 * @property string $postcode
 * @property string $city
 * @property string $country
 * @property string $contact_name
 * @property string $contact_phone
 * @property int $extra_work_days
 * @property bool $is_default
 * @property CarbonImmutable|null $archived_at
 */
final class DeliveryLocation extends Model
{
    use BelongsToTenant, HasUuids;

    public const int MAX_LOCATIONS = 50;

    public const int MAX_EXTRA_DAYS = 60;

    public const array COLUMNS = ['id', 'tenant_id', 'name', 'street', 'postcode', 'city', 'country', 'contact_name', 'contact_phone', 'extra_work_days', 'is_default', 'archived_at'];

    /** @var list<string> */
    protected $fillable = ['name', 'street', 'postcode', 'city', 'country', 'contact_name', 'contact_phone', 'extra_work_days'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'extra_work_days' => 'integer',
            'is_default' => 'boolean',
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * The address as it goes on a purchase order.
     *
     * @return array{name: string, street: string, postcode: string, city: string, country: string, contact: string}
     */
    public function address(string $company): array
    {
        return [
            'name' => $company,
            'street' => $this->street,
            'postcode' => $this->postcode,
            'city' => $this->city,
            'country' => $this->country,
            'contact' => implode(', ', array_filter([$this->contact_name, $this->contact_phone], static fn (string $part): bool => $part !== '')),
        ];
    }

    /**
     * @return array<string, string|int|bool>
     */
    public function view(): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'street' => $this->street, 'postcode' => $this->postcode, 'city' => $this->city, 'country' => $this->country,
            'contact_name' => $this->contact_name, 'contact_phone' => $this->contact_phone, 'extra_work_days' => $this->extra_work_days, 'is_default' => $this->is_default,
        ];
    }
}
