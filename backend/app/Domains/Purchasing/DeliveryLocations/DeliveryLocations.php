<?php

namespace App\Domains\Purchasing\DeliveryLocations;

use App\Domains\Purchasing\CustomerOrders\DeliveryAddress;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchasingConflict;
use App\Domains\Purchasing\PurchasingText;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Suppliers\SupplierDirectory;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The own delivery locations (Melding: TAK-0651) and which one a purchase order gets: the default of its supplier, else
 * the general default. Without any location the address of the company profile is used, as before.
 *
 * @phpstan-import-type Address from DeliveryAddress
 */
final class DeliveryLocations
{
    public function __construct(private readonly CompanyProfile $profile, private readonly SupplierDirectory $suppliers, private readonly Tenancy $tenancy) {}

    /**
     * The locations in use, the default first.
     *
     * @return list<DeliveryLocation>
     */
    public function all(): array
    {
        return array_values(DeliveryLocation::query()->select(DeliveryLocation::COLUMNS)->whereNull('archived_at')->orderByDesc('is_default')->orderByRaw('lower(name)')->get()->all());
    }

    /** The location a new order at this supplier gets; null without locations. */
    public function forSupplier(string $supplierId): ?DeliveryLocation
    {
        $own = $this->suppliers->deliveryLocation($supplierId);
        $location = $own === null ? null : $this->find($own);

        return $location ?? DeliveryLocation::query()->select(DeliveryLocation::COLUMNS)->where('is_default', true)->first();
    }

    /** A location in use, or null. */
    public function find(string $id): ?DeliveryLocation
    {
        return DeliveryLocation::query()->select(DeliveryLocation::COLUMNS)->whereNull('archived_at')->find($id);
    }

    /**
     * The delivery columns of an order that goes to our own location; without locations the address of the profile.
     *
     * @return array{delivery_kind: string, delivery_location_id: string|null, delivery_to: Address}
     */
    public function delivery(?DeliveryLocation $location): array
    {
        $profile = $this->profile->get();

        return [
            'delivery_kind' => PurchaseOrder::TO_WAREHOUSE,
            'delivery_location_id' => $location?->id,
            'delivery_to' => $location === null ? DeliveryAddress::warehouse($profile) : $location->address($profile['name']),
        ];
    }

    /**
     * Adds or changes a location. The concepts that go there get the new address; what was already sent stays as it was.
     *
     * @param  array<string, string|int>  $values
     */
    public function save(?DeliveryLocation $location, array $values, bool $default): DeliveryLocation
    {
        return DB::transaction(function () use ($location, $values, $default): DeliveryLocation {
            $this->lock();
            $others = DeliveryLocation::query()->select(DeliveryLocation::COLUMNS)->whereNull('archived_at')->when($location !== null, fn ($query) => $query->whereKeyNot($location?->id))->get();
            if ($location === null && $others->count() >= DeliveryLocation::MAX_LOCATIONS) {
                throw new PurchasingConflict('too_many', PurchasingText::get('delivery_location.too_many', ['max' => DeliveryLocation::MAX_LOCATIONS]));
            }
            $name = Str::lower((string) $values['name']);
            if ($others->contains(static fn (DeliveryLocation $other): bool => Str::lower($other->name) === $name)) {
                throw ValidationException::withMessages(['name' => [PurchasingText::get('delivery_location.name_taken')]]);
            }
            $current = $location === null ? new DeliveryLocation : DeliveryLocation::query()->whereNull('archived_at')->lockForUpdate()->findOrFail($location->id);
            // There is always exactly one default: the first location is it, and it moves by choosing another.
            $default = $default || $current->is_default || ! $others->contains(static fn (DeliveryLocation $other): bool => $other->is_default);
            if ($default) {
                DeliveryLocation::query()->where('is_default', true)->when($location !== null, fn ($query) => $query->whereKeyNot($location?->id))->update(['is_default' => false]);
            }
            $current->fill($values)->forceFill(['is_default' => $default])->save();
            if ($location !== null) {
                PurchaseOrder::query()->where('delivery_location_id', $current->id)->where('status', PurchaseOrder::CONCEPT)
                    ->update(['delivery_to' => json_encode($current->address($this->profile->get()['name']), JSON_THROW_ON_ERROR)]);
            }

            return $current;
        });
    }

    /**
     * Takes a location out of use. Orders that go there keep it; suppliers and concepts fall back on the general default.
     */
    public function archive(DeliveryLocation $location): void
    {
        DB::transaction(function () use ($location): void {
            $this->lock();
            $current = DeliveryLocation::query()->whereNull('archived_at')->lockForUpdate()->findOrFail($location->id);
            $next = null;
            if ($current->is_default) {
                if (DeliveryLocation::query()->whereNull('archived_at')->whereKeyNot($current->id)->exists()) {
                    throw new PurchasingConflict('is_default', PurchasingText::get('delivery_location.is_default'));
                }
            } else {
                $next = DeliveryLocation::query()->select(DeliveryLocation::COLUMNS)->where('is_default', true)->first();
            }
            $current->forceFill(['archived_at' => now(), 'is_default' => false])->save();
            $this->suppliers->forgetDeliveryLocation($current->id);
            $to = $this->delivery($next);
            PurchaseOrder::query()->where('delivery_location_id', $current->id)->where('status', PurchaseOrder::CONCEPT)
                ->update(['delivery_location_id' => $to['delivery_location_id'], 'delivery_to' => json_encode($to['delivery_to'], JSON_THROW_ON_ERROR)]);
        });
    }

    /** One change at a time, so two people never make two defaults or two locations with one name. */
    private function lock(): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['delivery-locations:'.$this->tenancy->id()]);
    }
}
