<?php

namespace App\Domains\Purchasing\Parcels;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchasingConflict;
use App\Domains\Purchasing\PurchasingText;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The parcels of a purchase order (Melding: TAK-0649, TAK-0650, TAK-0659): entered by staff or by the supplier
 * with its personal link. Nothing here mails the customer.
 */
final class Parcels
{
    public function __construct(private readonly AuditLog $audit) {}

    /**
     * Adds or changes a parcel by hand. A link without a readable number, or a text that is no link and no number, asks
     * for the number; a parcel with only a status is allowed for what cannot be followed.
     *
     * @param  array{link: string, number: string, carrier: string, status: string|null, expected_on: string|null}  $input
     */
    public function save(PurchaseOrder $order, ?Parcel $parcel, array $input, string $actorId): PurchaseOrder
    {
        $values = $this->values($input);

        return DB::transaction(function () use ($order, $parcel, $values, $actorId): PurchaseOrder {
            $locked = $this->locked($order);
            $current = $parcel === null ? new Parcel(['order_id' => $locked->id, 'created_by' => $actorId]) : Parcel::query()->where('order_id', $locked->id)->lockForUpdate()->findOrFail($parcel->id);
            $others = Parcel::query()->where('order_id', $locked->id)->when($current->exists, fn ($query) => $query->whereKeyNot($current->id));
            if (! $current->exists && $others->count() >= Parcel::MAX_PER_ORDER) {
                throw new PurchasingConflict('too_many', PurchasingText::get('parcel.too_many', ['max' => Parcel::MAX_PER_ORDER]));
            }
            if ($values['number'] !== '' && (clone $others)->where('number', $values['number'])->exists()) {
                throw ValidationException::withMessages(['link' => [PurchasingText::get('parcel.twice')]]);
            }
            $followsOther = $current->number !== $values['number'] || $current->carrier !== $values['carrier'];
            $current->fill([...$values, 'error' => $values['number'] === '' ? '' : Parcel::obstacle($values['number'], $values['carrier'])]);
            if ($followsOther) {
                // Another parcel: what was known belongs to the old number.
                $current->forceFill(['registered_at' => null, 'status' => '', 'detail' => '', 'status_at' => null, 'underway_at' => null, 'expected_on' => null, 'expected_from' => '', 'expected_to' => '', 'checked_at' => null]);
            }
            $current->save();
            $this->audit->record($parcel === null ? 'purchasing.parcel_added' : 'purchasing.parcel_changed', $actorId, ['number' => $locked->number, 'manual_status' => $current->manual_status]);
            if ($current->number !== '') {
                FollowParcelsJob::dispatch();
            }

            return $locked;
        });
    }

    public function delete(PurchaseOrder $order, Parcel $parcel, string $actorId): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $parcel, $actorId): PurchaseOrder {
            $locked = $this->locked($order);
            Parcel::query()->where('order_id', $locked->id)->findOrFail($parcel->id)->delete();
            $this->audit->record('purchasing.parcel_removed', $actorId, ['number' => $locked->number]);

            return $locked;
        });
    }

    /**
     * Adds the parcels of the supplier. The number decides: one that is there already is skipped, so sending twice does nothing,
     * and two parcels can share one general link. The answer
     * never tells what was there.
     *
     * @param  list<array{url: string, number: string, carrier: string}>  $parcels  checked by SupplierTrackingRequest
     * @return int how many were new; -1 when the order cannot hold them
     */
    public function addFromSupplier(PurchaseOrder $order, array $parcels): int
    {
        return DB::transaction(function () use ($order, $parcels): int {
            $locked = $this->locked($order);
            $existing = Parcel::query()->where('order_id', $locked->id)->get(['id', 'url', 'number']);
            $urls = [];
            $numbers = [];
            foreach ($existing as $known) {
                if ($known->number === '') {
                    $urls[$known->url] = true;
                } else {
                    $numbers[$known->number] = true;
                }
            }
            $new = [];
            foreach ($parcels as $parcel) {
                if (isset($urls[$parcel['url']]) || isset($numbers[$parcel['number']])) {
                    continue;
                }
                $numbers[$parcel['number']] = true;
                $new[] = $parcel;
            }
            if ($existing->count() + count($new) > Parcel::MAX_PER_ORDER) {
                return -1;
            }
            foreach ($new as $parcel) {
                Parcel::query()->create([...$parcel, 'order_id' => $locked->id, 'source' => Parcel::SUPPLIER, 'error' => Parcel::obstacle($parcel['number'], $parcel['carrier'])]);
            }
            if ($new !== []) {
                $this->audit->record('purchasing.parcels_by_supplier', null, ['number' => $locked->number, 'parcels' => count($new)]);
                FollowParcelsJob::dispatch();
            }

            return count($new);
        });
    }

    /**
     * @param  array{link: string, number: string, carrier: string, status: string|null, expected_on: string|null}  $input
     * @return array{url: string, number: string, carrier: string, manual_status: string|null, manual_expected_on: string|null}
     */
    private function values(array $input): array
    {
        $link = trim($input['link']);
        $number = TrackingLink::number($input['number']);
        if (trim($input['number']) !== '' && $number === '') {
            throw ValidationException::withMessages(['number' => [PurchasingText::get(TrackingLink::mailCode($input['number']) ? 'parcel.mail_code' : 'parcel.bad_number')]]);
        }
        $url = '';
        $carrier = $input['carrier'];
        if ($link !== '') {
            $clean = TrackingLink::clean((string) preg_replace('~^http://~i', 'https://', $link));
            if ($clean !== null) {
                $read = TrackingLink::read($clean, $number);
                $url = $clean;
                $carrier = $carrier !== '' ? $carrier : $read['carrier'];
                $number = $number !== '' ? $number : $read['number'];
            } elseif ($number === '') {
                // Somebody pasted the number itself.
                $number = str_contains($link, '/') ? '' : TrackingLink::number($link);
            }
            if ($clean === null && ($number === '' || str_contains($link, '/'))) {
                throw ValidationException::withMessages(['link' => [PurchasingText::get('parcel.bad_link')]]);
            }
            if ($number === '' && $input['status'] === null) {
                throw ValidationException::withMessages(['number' => [PurchasingText::get('parcel.no_number')]]);
            }
        } elseif ($number === '' && $input['status'] === null) {
            throw ValidationException::withMessages(['link' => [PurchasingText::get('parcel.empty')]]);
        }

        $carrier = $carrier !== '' ? $carrier : Carriers::ofNumber($number);

        return ['url' => $url, 'number' => $number, 'carrier' => $carrier, 'manual_status' => $input['status'], 'manual_expected_on' => $input['expected_on']];
    }

    private function locked(PurchaseOrder $order): PurchaseOrder
    {
        $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
        if (in_array($locked->status, [PurchaseOrder::CONCEPT, PurchaseOrder::CANCELLED], true)) {
            throw new PurchasingConflict('status', PurchasingText::get('parcel.only_ordered'));
        }

        return $locked;
    }
}
