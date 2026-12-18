<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Monitoring\MonitoringChecks;
use App\Domains\Monitoring\MonitoringSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Requests that still reach the old storefront are counted (Melding: TAK-0183): nginx mirrors them to /__old-shop-seen
 * with the FastCGI parameter SHOP_OLD_APP_HIT; the monitoring check oude-winkel-verkeer reports them for a day.
 */
final class OldShopTrafficTest extends TestCase
{
    use AnswersWithoutOldShop;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutOldShop();
    }

    /**
     * The outcome of the check.
     *
     * @return array<string, mixed>
     */
    private function check(): array
    {
        foreach (app(MonitoringChecks::class)->all() as $check) {
            if ($check['key'] === 'oude-winkel-verkeer') {
                return $check['run'](app(MonitoringSettings::class)->config());
            }
        }
        self::fail('The check oude-winkel-verkeer is missing.');
    }

    public function test_no_traffic_is_ok_with_a_line_of_information(): void
    {
        $result = $this->check();

        $this->assertTrue($result['ok']);
        $this->assertSame('Geen verzoeken naar de oude winkel-app in de laatste 24 uur.', $result['info']);
    }

    public function test_a_mirrored_request_is_counted_without_its_query(): void
    {
        CarbonImmutable::setTestNow('2026-12-17 20:30:00');
        $this->call('GET', '/__old-shop-seen', server: ['SHOP_OLD_APP_HIT' => '1', 'SHOP_ORIGINAL_URI' => '/bestelling/abc/?k=geheim'])->assertNoContent();
        $this->call('GET', '/__old-shop-seen', server: ['SHOP_OLD_APP_HIT' => '1', 'SHOP_ORIGINAL_URI' => '/__shop-vm/product/x/'])->assertNoContent();

        $result = $this->check();

        $this->assertFalse($result['ok']);
        $this->assertSame('waarschuwing', $result['severity']);
        $this->assertSame('2 verzoeken gingen in de laatste 24 uur nog naar de oude winkel-app (noodschakelaar of voorbeeldweergave). Laatste: /__shop-vm/product/x/ (17-12 21:30), /bestelling/abc/ (17-12 21:30).', $result['message']);
        $this->assertStringNotContainsString('geheim', $result['message']);
    }

    public function test_requests_older_than_a_day_no_longer_count(): void
    {
        CarbonImmutable::setTestNow('2026-12-16 10:00:00');
        $this->call('GET', '/__old-shop-seen', server: ['SHOP_OLD_APP_HIT' => '1', 'SHOP_ORIGINAL_URI' => '/'])->assertNoContent();
        CarbonImmutable::setTestNow('2026-12-17 12:00:00');

        $this->assertTrue($this->check()['ok']);
    }

    public function test_a_visitor_cannot_count_without_the_server_parameter(): void
    {
        $this->call('GET', '/__old-shop-seen', server: ['HTTP_SHOP_OLD_APP_HIT' => '1', 'SHOP_ORIGINAL_URI' => '/x'])->assertNotFound();

        $this->assertTrue($this->check()['ok']);
    }
}
