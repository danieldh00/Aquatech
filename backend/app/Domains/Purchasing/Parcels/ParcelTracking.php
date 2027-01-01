<?php

namespace App\Domains\Purchasing\Parcels;

use App\Domains\Purchasing\PurchaseOrder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Follows the parcels with 17TRACK (Melding: TAK-0649): a new number is registered once, after that every round reads
 * the last news. Only what the carrier really says is stored. A parcel that arrived, or is older than 120 days, is left alone.
 */
final class ParcelTracking
{
    public const int MAX_DAYS = 120;

    /** At most this many parcels per round, the longest unchecked first. */
    public const int ROUND = 400;

    private const array STATUSES = [
        'InfoReceived' => Parcel::ANNOUNCED, 'InTransit' => Parcel::UNDERWAY, 'OutForDelivery' => Parcel::OUT_FOR_DELIVERY, 'AvailableForPickup' => Parcel::AT_PICKUP_POINT,
        'Delivered' => Parcel::DELIVERED, 'DeliveryFailure' => Parcel::PROBLEM, 'Exception' => Parcel::PROBLEM, 'Expired' => Parcel::PROBLEM,
    ];

    /** Milestones that prove the parcel left the sender. */
    private const array MOVED = ['PickedUp', 'Departure', 'Arrival', 'OutForDelivery', 'AvailableForPickup', 'Delivered'];

    /** Numbers that 17TRACK refused: offered again only after staff saved the parcel. */
    private const array REFUSED = ['vervoerder', 'geweigerd'];

    public function __construct(private readonly SeventeenTrackSettings $settings, private readonly SeventeenTrackClient $client) {}

    /** One round; nothing happens without a key. */
    public function round(): void
    {
        if ($this->settings->key() === '') {
            return;
        }
        try {
            $this->register();
            $this->readNews();
        } catch (SeventeenTrackError $error) {
            // The key, the quota or the service: the same for every parcel. The parcels that wait for it say so.
            Log::warning('17TRACK round stopped', ['reason' => $error->reason, 'error' => $error->getMessage()]);
            $this->open()->whereNull('registered_at')->whereNotIn('error', self::REFUSED)->update(['error' => $error->reason]);
        }
    }

    /**
     * @return Builder<Parcel> parcels with a number that did not arrive yet, of orders that were not cancelled
     */
    private function open(): Builder
    {
        return Parcel::query()->where('number', '!=', '')->where('status', '!=', Parcel::DELIVERED)->where('created_at', '>=', now()->subDays(self::MAX_DAYS))
            ->whereIn('order_id', PurchaseOrder::query()->select('id')->where('status', '!=', PurchaseOrder::CANCELLED));
    }

    /**
     * @throws SeventeenTrackError
     */
    private function register(): void
    {
        // A number that 17TRACK refused is not offered again every hour; saving the parcel again does that.
        $parcels = $this->open()->whereNull('registered_at')->whereNotIn('error', self::REFUSED)->orderBy('created_at')->limit(self::ROUND)->get();
        foreach ($parcels->chunk(SeventeenTrackClient::BATCH) as $index => $chunk) {
            $this->pause($index);
            $answer = $this->client->register($this->questions($chunk));
            foreach ($chunk as $parcel) {
                $code = $answer['rejected'][$parcel->number] ?? null;
                if (isset($answer['accepted'][$parcel->number]) || $code === SeventeenTrackClient::ALREADY_REGISTERED) {
                    $this->store($parcel, static fn (Parcel $fresh): bool => $fresh->forceFill(['registered_at' => now(), 'error' => ''])->save());
                } elseif ($code !== null) {
                    $this->store($parcel, static fn (Parcel $fresh): bool => $fresh->forceFill(['error' => match ($code) {
                        SeventeenTrackClient::CARRIER_UNKNOWN => 'vervoerder', -18019907, -18019908 => SeventeenTrackError::LIMIT, default => 'geweigerd',
                    }])->save());
                }
            }
        }
    }

    /**
     * @throws SeventeenTrackError
     */
    private function readNews(): void
    {
        $parcels = $this->open()->whereNotNull('registered_at')->orderByRaw('checked_at is not null, checked_at')->limit(self::ROUND)->get();
        foreach ($parcels->chunk(SeventeenTrackClient::BATCH) as $index => $chunk) {
            $this->pause($index + 1);
            $answer = $this->client->news($this->questions($chunk));
            foreach ($chunk as $parcel) {
                try {
                    if (($answer['rejected'][$parcel->number] ?? null) === SeventeenTrackClient::NOT_REGISTERED) {
                        // Stopped at 17TRACK: the next round registers it again.
                        $this->store($parcel, static fn (Parcel $fresh): bool => $fresh->forceFill(['registered_at' => null])->save());

                        continue;
                    }
                    $info = $answer['accepted'][$parcel->number]['track_info'] ?? null;
                    $this->store($parcel, fn (Parcel $fresh) => $this->apply($fresh, is_array($info) ? $info : []));
                } catch (Throwable $error) {
                    // One odd answer must not stop the parcels behind it.
                    report($error);
                    Parcel::query()->whereKey($parcel->id)->update(['checked_at' => now()]);
                }
            }
        }
    }

    /**
     * Changes a parcel after an answer of 17TRACK. Staff may have given it another number or carrier while the question was
     * out; then the answer is about another parcel and is dropped.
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

    /**
     * Stores the news about one parcel.
     *
     * @param  array<array-key, mixed>  $info  track_info of 17TRACK
     */
    public function apply(Parcel $parcel, array $info): void
    {
        $now = CarbonImmutable::now();
        $latest = is_array($info['latest_status'] ?? null) ? $info['latest_status'] : [];
        $name = is_string($latest['status'] ?? null) ? $latest['status'] : '';
        $status = self::STATUSES[$name] ?? '';
        $parcel->checked_at = $now;
        // "Not found" after earlier news says nothing new.
        if ($status !== '') {
            $parcel->detail = mb_substr(is_string($latest['sub_status'] ?? null) && $latest['sub_status'] !== '' ? $latest['sub_status'] : $name, 0, 80);
            if ($status !== $parcel->status) {
                $parcel->forceFill(['status' => $status, 'status_at' => $now]);
            }
            $moved = in_array($status, [Parcel::UNDERWAY, Parcel::OUT_FOR_DELIVERY, Parcel::AT_PICKUP_POINT, Parcel::DELIVERED], true) || $this->hasMoved($info);
            $parcel->underway_at ??= $moved ? $now : null;
            $parcel->forceFill(self::expected($info));
        }
        $parcel->save();
    }

    /**
     * @param  array<array-key, mixed>  $info
     */
    private function hasMoved(array $info): bool
    {
        foreach (is_array($info['milestone'] ?? null) ? $info['milestone'] : [] as $step) {
            if (is_array($step) && in_array($step['key_stage'] ?? null, self::MOVED, true) && is_string($step['time_iso'] ?? null) && $step['time_iso'] !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * The date the carrier itself gives, with the time window when there is one. A date that 17TRACK worked out is a
     * guess and is not used.
     *
     * @param  array<array-key, mixed>  $info
     * @return array{expected_on: string|null, expected_from: string, expected_to: string}
     */
    public static function expected(array $info): array
    {
        $metrics = is_array($info['time_metrics'] ?? null) ? $info['time_metrics'] : [];
        $given = is_array($metrics['estimated_delivery_date'] ?? null) ? $metrics['estimated_delivery_date'] : [];
        $read = static function (mixed $value): ?array {
            // The clock of the carrier, as it stands in the text: the day there is the day of the delivery.
            if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}:\d{2}))?/', $value, $match) !== 1 || ! checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
                return null;
            }

            return ['day' => $match[1].'-'.$match[2].'-'.$match[3], 'time' => $match[4] ?? ''];
        };
        $from = $read($given['from'] ?? null);
        $to = $read($given['to'] ?? null);
        $last = $to ?? $from;
        if (($given['source'] ?? null) !== 'Official' || $last === null) {
            return ['expected_on' => null, 'expected_from' => '', 'expected_to' => ''];
        }
        $window = $from !== null && $to !== null && $from['day'] === $to['day'] && $from['time'] < $to['time'] && $from['time'] >= '05:00' && $to['time'] < '23:30';

        return ['expected_on' => $last['day'], 'expected_from' => $window ? $from['time'] : '', 'expected_to' => $window ? $to['time'] : ''];
    }

    /**
     * @param  Collection<int, Parcel>  $parcels
     * @return list<array{number: string, carrier: int|null}>
     */
    private function questions(Collection $parcels): array
    {
        $questions = [];
        foreach ($parcels as $parcel) {
            $questions[$parcel->number] = ['number' => $parcel->number, 'carrier' => Carriers::code($parcel->carrier)];
        }

        return array_values($questions);
    }

    /** 17TRACK takes three questions per second. */
    private function pause(int $index): void
    {
        if ($index > 0) {
            Sleep::for(400)->milliseconds();
        }
    }
}
