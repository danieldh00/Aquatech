<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Monitoring\MonitoringChecks;
use App\Domains\Monitoring\MonitoringSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The monitoring check "Snelheid webshop: oude en nieuwe pagina" (TAK-0161): it times the old and the new shop page
 * of the same address and shows the numbers; it reports only when a new page is much slower.
 */
final class ShopSsrSpeedCheckTest extends TestCase
{
    use RefreshDatabase;

    /** The search view model the check reads its sample addresses from. */
    private const SEARCH_MODEL = [
        'cards' => [['code' => 'DS.1', 'slug' => 'druppelslang', 'categorySlug' => 'druppelslangen']],
        'layout' => ['groups' => [['slug' => 'beregening', 'name' => 'Beregening']]],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.storefront.url' => 'http://storefront.test:8081', 'inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
    }

    /** @return array{ok: bool, skip?: bool, severity?: string, message?: string, info?: string} */
    private function checkResult(): array
    {
        foreach (app(MonitoringChecks::class)->all() as $check) {
            if ($check['key'] === 'shop-ssr-snelheid') {
                return $check['run'](app(MonitoringSettings::class)->config());
            }
        }
        $this->fail('The check does not exist.');
    }

    public function test_it_times_one_page_per_kind_for_the_old_and_the_new_path_and_shows_the_numbers(): void
    {
        Http::fake([
            'storefront.test:8081/__shop-vm/zoeken/?q=a' => Http::response(self::SEARCH_MODEL, 200, ['X-Shop-View-Model' => '1']),
            'storefront.test:8081/__shop-vm/*' => Http::response(['root' => '../'], 200, ['X-Shop-View-Model' => '1']),
            'storefront.test:8081/*' => Http::response('<html></html>', 200),
            'ssr.test:13714/*' => Http::response(['head' => ['<title>x</title>'], 'body' => '<body></body>']),
        ]);

        $result = $this->checkResult();

        $this->assertTrue($result['ok']);
        $info = $result['info'] ?? '';
        foreach (['Productpagina', 'Categoriepagina', 'Hoofdcategoriepagina', 'Zoekpagina', 'Over ons', 'Kennisbank', 'Advies'] as $label) {
            $this->assertStringContainsString($label.': oud ', $info);
        }
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/product/druppelslang/' && $request->header('X-Shop-Test') === ['1']);
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://storefront.test:8081/__shop-vm/kennisbank/' && $request->header('X-Shop-Test') === ['1']);
    }

    public function test_it_is_skipped_when_the_storefront_does_not_answer(): void
    {
        Http::fake(['storefront.test:8081/*' => Http::response('', 503)]);

        $this->assertTrue($this->checkResult()['skip'] ?? false);
    }
}
