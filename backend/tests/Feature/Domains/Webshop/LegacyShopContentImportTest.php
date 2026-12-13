<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use App\Domains\Webshop\Content\ContentDefaults;
use App\Domains\Webshop\Content\ShopContentItem;
use App\Domains\Webshop\Content\ShopImages;
use App\Domains\WorkOrders\LegacyWorkOrderImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * Taking the webshop content of the old app over (ADR 0138): parts cleaned again, pictures with the same id, waiting for
 * the old key; and the defaults that match the old app.
 */
final class LegacyShopContentImportTest extends TestCase
{
    use RefreshDatabase;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f201';

    private const string IMAGE = '0193a1c2-7d4e-7f00-8a00-00000000d001';

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFklEQVQImWM0TpvJwMDAxMDAwMDAAAAOHAE29GR5owAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.legacy_schema' => 'oude_inhoud_test']);
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA oude_inhoud_test;
            CREATE TABLE oude_inhoud_test.tenants (id uuid primary key, slug text, environment text, parent_id uuid, created_at timestamptz);
            CREATE TABLE oude_inhoud_test.shop_content (id uuid, tenant_id uuid, key text, draft text, published text, previous text, updated_at timestamptz,
                updated_by uuid, published_at timestamptz, published_by uuid);
            CREATE TABLE oude_inhoud_test.shop_images (id uuid, tenant_id uuid, name text, mime text, width bigint, height bigint, size bigint, data text,
                created_at timestamptz, created_by uuid);
            SQL);
        DB::table('oude_inhoud_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);
        $page = ['title' => 'Over ons', 'blocks' => [['type' => 'text', 'html' => '<p>Wij<script>x</script></p><img src="media:'.self::IMAGE.'" alt="Tuin">']], 'menu' => true, 'footer' => true, 'order' => 3];
        $rows = [
            ['key' => 'site', 'draft' => null, 'published' => json_encode(['notice' => ['text' => 'Oude mededeling']]), 'previous' => json_encode(['quote' => ['text' => 'Vorig']])],
            ['key' => 'menu', 'draft' => json_encode(['roots' => [['group' => 'elektra', 'name' => 'Stroom', 'slug' => 'elektra']]]), 'published' => null, 'previous' => null],
            ['key' => 'page:over-ons', 'draft' => '{kapot', 'published' => json_encode($page), 'previous' => null],
        ];
        foreach ($rows as $index => $row) {
            DB::table('oude_inhoud_test.shop_content')->insert([...$row, 'id' => '0193a1c2-7d4e-7f00-8a00-00000000e00'.$index, 'tenant_id' => self::OLD_TENANT,
                'updated_at' => '2026-05-01T10:00:00Z', 'updated_by' => '0193a1c2-7d4e-7f00-8a00-00000000ffff', 'published_at' => '2026-05-01T10:00:00Z', 'published_by' => null]);
        }
    }

    public function test_parts_come_cleaned_and_pictures_wait_for_the_key(): void
    {
        $key = random_bytes(32);
        DB::table('oude_inhoud_test.shop_images')->insert([
            'id' => self::IMAGE, 'tenant_id' => self::OLD_TENANT, 'name' => 'tuin.png', 'mime' => 'image/png', 'width' => 2, 'height' => 2, 'size' => 80,
            'data' => LegacyWorkOrderImport::sealFile((string) base64_decode(self::PNG), $key, self::OLD_TENANT.':shop-afbeelding:'.self::IMAGE),
            'created_at' => '2026-05-01T09:00:00Z', 'created_by' => null,
        ]);
        config(['database.legacy_master_key_file' => '']);

        $this->import(['--auto' => true])->assertSuccessful()->expectsOutputToContain('hoofdsleutel');
        $items = ShopContentItem::query()->get()->keyBy('key');
        $this->assertSame(['menu', 'page:over-ons', 'site'], $items->keys()->sort()->values()->all());
        $this->assertSame('Oude mededeling', data_get($items['site']->published, 'notice.text'));
        $this->assertEquals(ContentDefaults::site()['hero'], $items['site']->published['hero'] ?? null, 'completed with the defaults');
        $this->assertSame('Vorig', data_get($items['site']->previous, 'quote.text'));
        $this->assertNull($items['site']->updated_by, 'an unknown user is not linked');
        $this->assertSame('Stroom', data_get($items['menu']->draft, 'roots.1.name'));
        $this->assertNull($items['page:over-ons']->draft, 'a broken version is left out');
        $this->assertSame('<p>Wij</p><img src="media:'.self::IMAGE.'" alt="Tuin">', data_get($items['page:over-ons']->published, 'blocks.0.html'));
        $this->assertSame([], app(ShopImages::class)->list());
        $this->assertFalse((new Settings)->isStored('shopContentImport'), 'runs again at the next start');

        $keyFile = tempnam(sys_get_temp_dir(), 'sleutel');
        file_put_contents($keyFile, bin2hex($key));
        config(['database.legacy_master_key_file' => $keyFile]);
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(3, ShopContentItem::query()->count(), 'nothing twice');
        $this->assertSame(base64_decode(self::PNG), app(ShopImages::class)->file(self::IMAGE)['bytes'] ?? null);
        $this->assertTrue((new Settings)->isStored('shopContentImport'));
        unlink($keyFile);
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->import(['--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, ShopContentItem::query()->count());
    }

    public function test_defaults_match_the_old_app(): void
    {
        $hub = base_path('../hub/backend/src/webshop');
        if (! is_dir($hub)) {
            $this->markTestSkipped('Geen oude app naast de nieuwe.');
        }
        $tree = json_decode((string) file_get_contents($hub.'/category-tree.json'), true);
        $this->assertSame($tree, ContentDefaults::menuRoots(), 'run scripts/omzetting/shop-content-defaults.mjs');
        $assets = array_values(array_filter((array) scandir($hub.'/assets'), static fn (mixed $name): bool => is_string($name) && preg_match('/\.(png|jpe?g|webp)$/i', $name) === 1));
        sort($assets);
        $this->assertSame($assets, ContentDefaults::assets(), 'run scripts/omzetting/shop-content-defaults.mjs');
    }

    /** @param  array<string, mixed>  $options */
    private function import(array $options): PendingCommand
    {
        $command = $this->artisan('webshop-inhoud:import-oud', $options);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
