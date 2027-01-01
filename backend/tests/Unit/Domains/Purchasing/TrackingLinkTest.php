<?php

namespace Tests\Unit\Domains\Purchasing;

use App\Domains\Purchasing\Parcels\ParcelTracking;
use App\Domains\Purchasing\Parcels\TrackingLink;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Reading the number and the carrier from a track & trace link, and refusing unsafe links (Melding: TAK-0649, TAK-0650).
 */
final class TrackingLinkTest extends TestCase
{
    /** @return array<string, array{string, string, string}> */
    public static function links(): array
    {
        return [
            'DHL' => ['https://www.dhl.com/it-en/home/tracking/tracking-parcel.html?submit=1&tracking-id=JD014600006281230704', 'JD014600006281230704', 'dhl'],
            'DHL Germany' => ['https://www.dhl.de/de/privatkunden/pakete-empfangen/verfolgen.html?piececode=00340434161094015902', '00340434161094015902', 'dhl-de'],
            'DHL Express' => ['https://mydhl.express.dhl/nl/nl/tracking.html#/results?id=1234567890', '1234567890', 'dhl-express'],
            'DPD' => ['https://tracking.dpd.de/status/en_US/parcel/05212345678901', '05212345678901', 'dpd'],
            'BRT' => ['https://vas.brt.it/vas/sped_det_show.hsm?referer=sped_numspe_par.htm&Nspediz=123456789012', '123456789012', 'brt'],
            'UPS' => ['https://www.ups.com/track?loc=en_US&tracknum=1Z999AA10123456784', '1Z999AA10123456784', 'ups'],
            'unknown carrier' => ['https://track.corriere-rossi.it/?tracking=AB12345678', 'AB12345678', ''],
            'no number' => ['https://www.dhl.com/it-en/home/tracking.html', '', 'dhl'],
            'two numbers' => ['https://www.ups.com/track?tracknum=1Z999AA10123456784,1Z999AA10123456785', '', 'ups'],
            'look-alike host' => ['https://dhl.com.pakket-volgen.nl/?tracking-id=JD014600006281230704', 'JD014600006281230704', ''],
        ];
    }

    #[DataProvider('links')]
    public function test_it_reads_the_number_and_the_carrier(string $url, string $number, string $carrier): void
    {
        $this->assertSame($url, TrackingLink::clean($url));
        $this->assertSame(['number' => $number, 'carrier' => $carrier], TrackingLink::read($url));
    }

    /** @return array<int, array{string}> */
    public static function unsafe(): array
    {
        return [
            ['http://www.dhl.com/?id=123456'], ['javascript:alert(1)'], ['data:text/html,x'], ['//dhl.com/x'], ['https://127.0.0.1/x'], ['https://[::1]/x'], ['https://2130706433/x'], ['https://localhost/x'],
            ['https://hub-web.internal/x'], ['https://user:pass@dhl.com/x'], ['https://dhl.com@evil.example.com/x'], ['https://dhl.com:8443/x'], ["https://dhl.com/x\nhttps://evil.nl"], ['https://dhl.com/"><script>'],
            ['https://dhl.com/'.str_repeat('a', 500)], ['123456789'], [''],
        ];
    }

    #[DataProvider('unsafe')]
    public function test_it_refuses_an_unsafe_link(string $url): void
    {
        $this->assertNull(TrackingLink::clean($url));
    }

    public function test_only_a_date_of_the_carrier_itself_counts(): void
    {
        $info = static fn (string $source, ?string $from, ?string $to): array => ['time_metrics' => ['estimated_delivery_date' => ['source' => $source, 'from' => $from, 'to' => $to]]];
        $this->assertSame(['expected_on' => '2027-01-07', 'expected_from' => '10:00', 'expected_to' => '12:00'], ParcelTracking::expected($info('Official', '2027-01-07T10:00:00+01:00', '2027-01-07T12:00:00+01:00')));
        $this->assertSame(['expected_on' => '2027-01-07', 'expected_from' => '', 'expected_to' => ''], ParcelTracking::expected($info('Official', '2027-01-07T00:00:00+01:00', '2027-01-07T23:59:00+01:00')));
        $this->assertSame('2027-01-08', ParcelTracking::expected($info('Official', '2027-01-07', '2027-01-08'))['expected_on']);
        $this->assertNull(ParcelTracking::expected($info('17TRACK', '2027-01-07', '2027-01-08'))['expected_on']);
        $this->assertNull(ParcelTracking::expected($info('Official', '2027-02-31', null))['expected_on']);
    }
}
