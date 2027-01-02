<?php

namespace App\Domains\Purchasing\Parcels;

/**
 * What a carrier says about one parcel (Melding: TAK-0649), the same for every carrier. Holds no name, address or signature.
 */
final readonly class CarrierNews
{
    /**
     * @param  string  $status  one of the statuses of Parcel, or '' when the carrier says nothing we know
     * @param  string  $detail  the code of the carrier, for staff
     * @param  bool  $moved  it really left the sender
     * @param  string|null  $expectedOn  the day the carrier itself gives
     */
    public function __construct(
        public string $status,
        public string $detail = '',
        public bool $moved = false,
        public ?string $expectedOn = null,
        public string $expectedFrom = '',
        public string $expectedTo = '',
    ) {}

    /**
     * The day and, when the carrier gives one, the time window of a delivery.
     *
     * @return array{0: string|null, 1: string, 2: string}
     */
    public static function window(mixed $from, mixed $to): array
    {
        $start = self::clock($from);
        $end = self::clock($to);
        $last = $end ?? $start;
        if ($last === null) {
            return [null, '', ''];
        }
        // A whole day is no window.
        $exact = $start !== null && $end !== null && $start[0] === $end[0] && $start[1] < $end[1] && $start[1] >= '05:00' && $end[1] < '23:30';

        return [$last[0], $exact ? $start[1] : '', $exact ? $end[1] : ''];
    }

    /**
     * The clock of the carrier, as it stands in the text: the day there is the day of the delivery.
     *
     * @return array{0: string, 1: string}|null
     */
    private static function clock(mixed $value): ?array
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}:\d{2}))?/', trim($value), $match) !== 1 || ! checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            return null;
        }

        return [$match[1].'-'.$match[2].'-'.$match[3], $match[4] ?? ''];
    }
}
