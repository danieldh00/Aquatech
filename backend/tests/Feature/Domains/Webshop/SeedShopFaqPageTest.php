<?php

namespace Tests\Feature\Domains\Webshop;

use App\Support\Tenancy\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The page "Veelgestelde vragen" that the footer and the contact page link to must exist (it used to be a 404 until
 * someone wrote it in Beheer): the migration makes it for organisations with webshop content and never touches one that exists.
 */
final class SeedShopFaqPageTest extends TestCase
{
    use RefreshDatabase;

    private function run_(): void
    {
        $migration = require database_path('migrations/0645_seed_shop_faq_page.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up'));
        $migration->up();
    }

    private function content(string $tenantId, string $key, ?string $json = null): void
    {
        DB::table('shop_content')->insert([
            'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'key' => $key, 'draft' => $json, 'published' => $json,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_faq_page_is_published_for_a_shop_with_content_and_an_existing_page_stays(): void
    {
        $withShop = Tenant::query()->create(['name' => 'Met webshop'])->id;
        $own = Tenant::query()->create(['name' => 'Eigen tekst'])->id;
        $without = Tenant::query()->create(['name' => 'Zonder webshop'])->id;
        $this->content($withShop, 'site', '{}');
        $this->content($own, 'page:veelgestelde-vragen', '{"slug":"veelgestelde-vragen","title":"Mijn tekst","blocks":[]}');

        $this->run_();

        $page = DB::table('shop_content')->where('tenant_id', $withShop)->where('key', 'page:veelgestelde-vragen')->first();
        $this->assertNotNull($page);
        $published = json_decode(is_string($page->published) ? $page->published : '', true);
        $this->assertIsArray($published);
        $this->assertSame('Veelgestelde vragen', $published['title']);
        $blocks = $published['blocks'] ?? null;
        $this->assertIsArray($blocks);
        $first = $blocks[0] ?? null;
        $this->assertIsArray($first);
        $this->assertSame('faq', $first['type'] ?? null);
        $this->assertNotNull($page->published_at);
        $this->assertStringNotContainsString('afhalen', mb_strtolower(is_string($page->published) ? $page->published : ''));

        $ownPublished = DB::table('shop_content')->where('tenant_id', $own)->where('key', 'page:veelgestelde-vragen')->value('published');
        $this->assertIsString($ownPublished);
        $this->assertStringContainsString('Mijn tekst', $ownPublished);
        $this->assertSame(0, DB::table('shop_content')->where('tenant_id', $without)->count());

        $this->run_();
        $this->assertSame(1, DB::table('shop_content')->where('tenant_id', $withShop)->where('key', 'page:veelgestelde-vragen')->count());
    }
}
