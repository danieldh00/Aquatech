<?php

namespace App\Domains\Purchasing\Parcels;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchasingConflict;
use App\Domains\Purchasing\PurchasingText;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The parcels of a purchase order for a customer order (Melding: TAK-0649, TAK-0650): entered by staff or by the supplier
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
            $current->fill([...$values, 'error' => '']);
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
     * Adds the links of the supplier. A link that is there already is skipped, so sending twice does nothing. The answer
     * never tells what was there.
     *
     * @param  list<string>  $links  checked with TrackingLink::clean
     * @return int how many were new; -1 when the order cannot hold them
     */
    public function addFromSupplier(PurchaseOrder $order, array $links): int
    {
        return DB::transaction(function () use ($order, $links): int {
            $locked = $this->locked($order);
            $existing = Parcel::query()->where('order_id', $locked->id)->get(['id', 'url', 'number']);
            $urls = [];
            $numbers = [];
            foreach ($existing as $parcel) {
                $urls[$parcel->url] = true;
                $numbers[$parcel->number] = true;
            }
            $new = [];
            foreach ($links as $link) {
                $read = TrackingLink::read($link);
                if (isset($urls[$link]) || ($read['number'] !== '' && isset($numbers[$read['number']]))) {
                    continue;
                }
                $urls[$link] = true;
                if ($read['number'] !== '') {
                    $numbers[$read['number']] = true;
                }
                $new[] = ['url' => $link, ...$read];
            }
            if ($existing->count() + count($new) > Parcel::MAX_PER_ORDER) {
                return -1;
            }
            foreach ($new as $parcel) {
                Parcel::query()->create([...$parcel, 'order_id' => $locked->id, 'source' => Parcel::SUPPLIER, 'error' => $parcel['number'] === '' ? Parcel::NO_NUMBER : '']);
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
            throw ValidationException::withMessages(['number' => [PurchasingText::get('parcel.bad_number')]]);
        }
        $url = '';
        $carrier = $input['carrier'];
        if ($link !== '') {
            $clean = TrackingLink::clean((string) preg_replace('~^http://~i', 'https://', $link));
            if ($clean !== null) {
                $read = TrackingLink::read($clean);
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

        return ['url' => $url, 'number' => $number, 'carrier' => $carrier, 'manual_status' => $input['status'], 'manual_expected_on' => $input['expected_on']];
    }

    private function locked(PurchaseOrder $order): PurchaseOrder
    {
        $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
        if ($locked->web_order_id === null) {
            throw new PurchasingConflict('not_customer_order', PurchasingText::get('customer_order.not_customer_order'));
        }
        if (in_array($locked->status, [PurchaseOrder::CONCEPT, PurchaseOrder::CANCELLED], true)) {
            throw new PurchasingConflict('status', PurchasingText::get('parcel.only_ordered'));
        }

        return $locked;
    }
}
