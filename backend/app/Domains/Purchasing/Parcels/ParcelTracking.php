<?php

namespace App\Domains\Purchasing\Parcels;

use App\Domains\Purchasing\PurchaseOrder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Follows the parcels at the carrier itself (Melding: TAK-0649), for the carriers that offer an API for it (`Carriers::ALL`).
 * Only what the carrier really says is stored. A parcel that arrived, or is older than 120 days, is left alone.
 */
final class ParcelTracking
{
    public const int MAX_DAYS = 120;

    /** A new number can take a day before the carrier knows it. */
    public const int UNKNOWN_AFTER_HOURS = 24;

    public function __construct(private readonly DhlEcommerceClient $ecommerce, private readonly DhlUnifiedClient $unified) {}

    public function round(): void
    {
        $this->follow(Carriers::DHL_ECOMMERCE, $this->ecommerce);
        $this->follow(Carriers::DHL_UNIFIED, $this->unified);
        $this->forget();
    }

    private function follow(string $api, CarrierClient $client): void
    {
        $due = $this->open($api)->where(static fn (Builder $either): Builder => $either->whereNull('checked_at')->orWhere('checked_at', '<=', now()->subMinutes($client->interval())))
            ->orderByRaw('checked_at is not null, checked_at')->limit($client->perRound())->get();
        foreach ($due->values() as $index => $parcel) {
            if ($index > 0) {
                Sleep::for($client->pause())->seconds();
            }
            try {
                $news = $client->news($parcel->number);
                $this->store($parcel, fn (Parcel $fresh) => $this->apply($fresh, $news));
            } catch (CarrierError $error) {
                // The key, the limit or the service: the same for every parcel of this carrier. Without a key all of them stand
                // still; after the rest only the ones we know nothing about say so.
                if ($error->reason !== CarrierError::KEY) {
                    Log::warning('Parcel tracking stopped', ['api' => $api, 'reason' => $error->reason, 'error' => $error->getMessage()]);
                }
                if ($error->reason === CarrierError::DOWN) {
                    // To the back of the queue: an error about this one number must not hold up the others every round.
                    Parcel::query()->whereKey($parcel->id)->update(['checked_at' => now()]);
                }
                $this->open($api)->when($error->reason !== CarrierError::KEY, static fn (Builder $query): Builder => $query->whereNull('registered_at'))->update(['error' => $error->reason]);

                return;
            } catch (Throwable $error) {
                // One odd answer must not stop the parcels behind it.
                report($error);
                Parcel::query()->whereKey($parcel->id)->update(['checked_at' => now()]);
            }
        }
    }

    /**
     * @return Builder<Parcel> parcels of this API that are still to come and that nobody handles by hand
     */
    private function open(string $api): Builder
    {
        return Parcel::query()->whereIn('carrier', Carriers::of($api))->where('number', '!=', '')->where('status', '!=', Parcel::DELIVERED)
            ->where(static fn (Builder $either): Builder => $either->whereNull('manual_status')->orWhere('manual_status', '!=', Parcel::DELIVERED))
            ->where('created_at', '>=', now()->subDays(self::MAX_DAYS))
            ->whereIn('order_id', PurchaseOrder::query()->select('id')->whereIn('status', [PurchaseOrder::ORDERED, PurchaseOrder::PARTLY_RECEIVED]));
    }

    /**
     * Changes a parcel after an answer. Staff may have given it another number or carrier while the question was out; then the
     * answer is about another parcel and is dropped.
     *
     * @param  callable(Parcel): mixed  $change
     */
    private function store(Parcel $asked, callable $change): void
    {
        DB::transaction(static function () use ($asked, $change): void {
            $fresh = Parcel::query()->lockForUpdate()->find($asked->id);
            if ($fresh !== null && $fresh->number === $asked->number && $fresh->carrier === $asked->carrier) {
                $change($fresh);
            }
        });
    }

    /** Stores the news about one parcel; null when the carrier does not know the number. */
    public function apply(Parcel $parcel, ?CarrierNews $news): void
    {
        $now = CarbonImmutable::now();
        $parcel->forceFill(['checked_at' => $now, 'registered_at' => $parcel->registered_at ?? $now]);
        if ($news === null) {
            // Right after it was sent that is normal. "Unknown" after earlier news says nothing new.
            $parcel->error = $parcel->status === '' && $parcel->created_at?->addHours(self::UNKNOWN_AFTER_HOURS)->isPast() === true ? Parcel::UNKNOWN_NUMBER : '';
        } else {
            $parcel->error = '';
            if ($news->status !== '') {
                $parcel->detail = mb_substr($news->detail, 0, 80);
                if ($news->status !== $parcel->status) {
                    $parcel->forceFill(['status' => $news->status, 'status_at' => $now]);
                }
                $parcel->underway_at ??= $news->moved ? $now : null;
                $parcel->forceFill(['expected_on' => $news->expectedOn, 'expected_from' => $news->expectedFrom, 'expected_to' => $news->expectedTo]);
            }
        }
        $parcel->save();
    }

    /**
     * DHL asks to delete its tracking data, the number included, 30 days after the delivery. That it arrived stays. Delivered
     * is what DHL says, what staff set by hand, or an order that is closed: from then on nobody asks DHL any more.
     */
    private function forget(): void
    {
        $before = now()->subDays(DhlUnifiedClient::KEEP_DAYS);
        Parcel::query()->whereIn('carrier', Carriers::of(Carriers::DHL_UNIFIED))->where('number', '!=', '')
            ->where(static fn (Builder $either): Builder => $either
                ->where(static fn (Builder $query): Builder => $query->where('status', Parcel::DELIVERED)->where('status_at', '<', $before))
                ->orWhere(static fn (Builder $query): Builder => $query->where('manual_status', Parcel::DELIVERED)->where('manual_at', '<', $before))
                // A number typed later on an old order holds no DHL data yet.
                ->orWhere(static fn (Builder $query): Builder => $query->where('created_at', '<', $before)
                    ->whereIn('order_id', PurchaseOrder::query()->select('id')->where('closed_at', '<', $before))))
            ->update(['number' => '', 'url' => '', 'detail' => '', 'expected_on' => null, 'expected_from' => '', 'expected_to' => '', 'updated_at' => now()]);
    }
}
