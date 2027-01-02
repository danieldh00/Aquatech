<?php

namespace Tests\Unit\Domains\Purchasing;

use App\Domains\Purchasing\Parcels\CarrierNews;
use App\Domains\Purchasing\Parcels\Carriers;
use App\Domains\Purchasing\Parcels\DhlEcommerceClient;
use App\Domains\Purchasing\Parcels\DhlUnifiedClient;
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
            'look-alike host' => ['https://dhl.com.pakket-volgen.nl/?tracking-id=JD014600006281230704', 'JD014600006281230704', 'dhl'],
            'DHL mail' => ['https://my.dhlecommerce.nl/go-track-trace?tc=3SDFC0594200849', '3SDFC0594200849', 'dhl-nl'],
            'DHL short link' => ['https://secure.dhlecommerce.nl/lnk/CID1234567890', '', 'dhl-nl'],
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

    /** @return array<string, array{string, string, string}> */
    public static function numbers(): array
    {
        return [
            'DHL label' => ['JVGL 0612 3456 0000 0001', 'JVGL0612345600000001', 'dhl-nl'], 'DHL 3S' => ['3SDFC0594200849', '3SDFC0594200849', 'dhl-nl'], 'PostNL' => ['3SABCD1234567', '3SABCD1234567', 'postnl'],
            'DHL Germany' => ['00340434161094015902', '00340434161094015902', 'dhl-de'], 'a code from a mail' => ['CID1234567890', '', ''], 'unknown' => ['AB12345678', 'AB12345678', ''],
        ];
    }

    #[DataProvider('numbers')]
    public function test_a_number_tells_the_carrier_when_only_one_can_have_it(string $typed, string $number, string $carrier): void
    {
        $this->assertSame([$number, $carrier], [TrackingLink::number($typed), Carriers::ofNumber(TrackingLink::number($typed))]);
    }

    public function test_the_time_of_a_carrier_is_a_window_only_within_one_day(): void
    {
        $this->assertSame(['2027-01-07', '10:00', '12:00'], CarrierNews::window('2027-01-07T10:00:00+01:00', '2027-01-07T12:00:00+01:00'));
        $this->assertSame(['2027-01-07', '', ''], CarrierNews::window('2027-01-07T00:00:00+01:00', '2027-01-07T23:59:00+01:00'));
        $this->assertSame(['2027-01-08', '', ''], CarrierNews::window('2027-01-07', '2027-01-08'));
        $this->assertSame([null, '', ''], CarrierNews::window('2027-02-31', null));
    }

    /** @return array<string, array{list<array{0: string, 1: string, 2?: string}>, string|null, string, bool, string|null}> events (category, status, planned day), deliveredAt */
    public static function ecommerce(): array
    {
        $planned = '2027-01-07T14:00:00.000+01:00/2027-01-07T18:00:00.000+01:00';

        return [
            'registered' => [[['LEG', 'LEG_CREATED']], null, 'aangemeld', false, null],
            'announced' => [[['LEG', 'LEG_CREATED'], ['DATA_RECEIVED', 'PRENOTIFICATION_RECEIVED']], null, 'aangemeld', false, null],
            'planned' => [[['UNDERWAY', 'PARCEL_SORTED_AT_HUB'], ['UNDERWAY', 'DELIVERY_PLANNED_IN_ROUTE', $planned], ['LEG', 'LEG_REFERENCE_ADDED']], null, 'onderweg', true, '2027-01-07'],
            'data after the first scan' => [[['UNDERWAY', 'PARCEL_SORTED_AT_HUB'], ['DATA_RECEIVED', 'PRENOTIFICATION_RECEIVED']], null, 'onderweg', true, null],
            'problem' => [[['UNDERWAY', 'X', $planned], ['PROBLEM', 'MISSORT', $planned]], null, 'probleem', true, null],
            'found again' => [[['PROBLEM', 'MISSORT'], ['UNDERWAY', 'PARCEL_ARRIVED_AT_LOCAL_DEPOT']], null, 'onderweg', true, null],
            'out for delivery' => [[['IN_DELIVERY', 'OUT_FOR_DELIVERY', $planned]], null, 'bezorging', true, '2027-01-07'],
            'at a service point' => [[['DELIVERED', 'DELIVERED_AT_PARCELSHOP']], null, 'afhaalpunt', true, null],
            'delivered' => [[['IN_DELIVERY', 'OUT_FOR_DELIVERY', $planned], ['DELIVERED', 'DELIVERED', $planned]], '2027-01-07T16:58:41.000+01:00', 'bezorgd', true, null],
            'nothing' => [[], null, '', false, null],
        ];
    }

    /** @param  list<array{0: string, 1: string, 2?: string}>  $events */
    #[DataProvider('ecommerce')]
    public function test_it_reads_the_events_of_dhl_ecommerce(array $events, ?string $deliveredAt, string $status, bool $moved, ?string $day): void
    {
        $rows = [];
        foreach ($events as $index => $event) {
            $rows[] = ['category' => $event[0], 'status' => $event[1], 'timestamp' => '2027-01-0'.($index + 1).'T10:00:00.000Z', ...(isset($event[2]) ? ['plannedDeliveryTimeframe' => $event[2]] : [])];
        }
        // The order of the answer does not count, the time does.
        $news = DhlEcommerceClient::read(['events' => array_reverse($rows), ...($deliveredAt === null ? [] : ['deliveredAt' => $deliveredAt])]);
        $this->assertSame([$status, $moved, $day, $day === null ? '' : '14:00'], [$news->status, $news->moved, $news->expectedOn, $news->expectedFrom]);
    }

    public function test_it_reads_the_answer_of_dhl_unified(): void
    {
        $read = static fn (array $status, array $more = []): array => (static fn (CarrierNews $news): array => [$news->status, $news->moved, $news->expectedOn, $news->expectedFrom])(DhlUnifiedClient::read(['status' => $status, ...$more]));
        $this->assertSame(['aangemeld', false, '2027-01-08', ''], $read(['statusCode' => 'pre-transit'], ['estimatedTimeOfDelivery' => '2027-01-08T00:00:00Z']));
        $this->assertSame(['onderweg', true, '2027-01-07', '10:00'], $read(['statusCode' => 'transit', 'description' => 'Departed'], ['estimatedDeliveryTimeFrame' => ['estimatedFrom' => '2027-01-07T10:00:00', 'estimatedThrough' => '2027-01-07T12:00:00']]));
        $this->assertSame(['bezorging', true, null, ''], $read(['statusCode' => 'transit', 'description' => 'Shipment is out for delivery']));
        $this->assertSame(['bezorgd', true, null, ''], $read(['statusCode' => 'delivered'], ['estimatedTimeOfDelivery' => '2027-01-08']));
        $this->assertSame(['probleem', false, null, ''], $read(['statusCode' => 'failure']));
        $this->assertSame(['', false, null, ''], $read(['statusCode' => 'unknown']));
    }
}
