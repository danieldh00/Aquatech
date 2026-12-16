<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Monitoring\MonitoringChecks;
use App\Domains\Monitoring\MonitoringSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The monitoring check "Verpakkingen in de webshop" (TAK-0135): an article whose packagings are all inactive or not for
 * everyone has no Verpakking list in the shop; the check names it.
 */
final class ShopPackagingsCheckTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    /** @return array{ok: bool, skip?: bool, severity?: string, message?: string} */
    private function checkResult(): array
    {
        foreach (app(MonitoringChecks::class)->all() as $check) {
            if ($check['key'] === 'webshop-verpakkingen') {
                return $check['run'](app(MonitoringSettings::class)->config());
            }
        }
        $this->fail('The check does not exist.');
    }

    public function test_an_article_without_a_packaging_the_shop_can_show_is_reported(): void
    {
        $good = $this->shopArticle('GOED', 1000);
        $this->packaging($good, 'DOOS', 12);
        $this->assertTrue($this->checkResult()['ok']);

        $inactive = $this->shopArticle('UIT', 1000);
        $this->packaging($inactive, 'DOOS', 12, ['active' => false]);
        $business = $this->shopArticle('ZAKELIJK', 1000);
        $this->packaging($business, 'DOOS', 12, ['audience' => 'zakelijk']);

        $result = $this->checkResult();
        $this->assertFalse($result['ok']);
        $this->assertSame('waarschuwing', $result['severity'] ?? null);
        $this->assertStringContainsString('UIT, ZAKELIJK', $result['message'] ?? '');
        $this->assertStringNotContainsString('GOED', $result['message'] ?? '');
    }
}
