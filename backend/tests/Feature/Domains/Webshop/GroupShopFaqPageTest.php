<?php

namespace Tests\Feature\Domains\Webshop;

use App\Support\Tenancy\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The default FAQ page gets topics and a contact call-to-action; an edited page is left alone. */
final class GroupShopFaqPageTest extends TestCase
{
    use RefreshDatabase;

    private function migrate(string $file): void
    {
        $migration = require database_path('migrations/'.$file);
        $this->assertInstanceOf(Migration::class, $migration);
        $migration->up();
    }

    public function test_default_page_is_grouped_and_an_edited_page_stays(): void
    {
        $default = Tenant::query()->create(['name' => 'Standaard'])->id;
        $edited = Tenant::query()->create(['name' => 'Bewerkt'])->id;
        DB::table('shop_content')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $default, 'key' => 'site', 'draft' => '{}', 'published' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $this->migrate('0645_seed_shop_faq_page.php');
        $mine = '{"slug":"veelgestelde-vragen","title":"Mijn tekst","blocks":[]}';
        DB::table('shop_content')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $edited, 'key' => 'page:veelgestelde-vragen', 'draft' => $mine, 'published' => $mine, 'created_at' => now(), 'updated_at' => now()]);

        $this->migrate('0646_group_shop_faq_page.php');

        $page = json_decode((string) DB::table('shop_content')->where('tenant_id', $default)->where('key', 'page:veelgestelde-vragen')->value('published'), true);
        $topics = array_values(array_unique(array_column($page['blocks'][0]['items'], 'topic')));
        $this->assertSame(['Bezorgen', 'Betalen & btw', 'Retourneren', 'Defect & klachten'], $topics);
        $this->assertSame('cta', $page['blocks'][1]['type']);
        $this->assertSame('contact/', $page['blocks'][1]['link']);
        $this->assertSame('Mijn tekst', json_decode((string) DB::table('shop_content')->where('tenant_id', $edited)->where('key', 'page:veelgestelde-vragen')->value('published'), true)['title']);
    }
}
