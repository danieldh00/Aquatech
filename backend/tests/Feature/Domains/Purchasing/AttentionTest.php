<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * "Aandacht nodig", "Recent vastgelegd" and "onderweg" of the mobile app (Melding: TAK-0036): which orders and containers
 * need attention, the last conversations, and what of an article is on the way, without prices.
 */
final class AttentionTest extends TestCase
{
    use PurchasingTestHelpers, RefreshDatabase;

    /** Signs in a user whose role has voorraad and Mobiele app: inkoop and artikel. */
    private function appUser(): User
    {
        $role = DB::table('roles')->where('key', 'installateur')->first(['id', 'rights']);
        $this->assertNotNull($role);
        $raw = $role->rights;
        $rights = is_string($raw) ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : [];
        $this->assertIsArray($rights);
        DB::table('roles')->where('id', $role->id)->update(['rights' => json_encode([...$rights, 'mobiel.app', 'mobiel.inkoop', 'mobiel.artikelen'], JSON_THROW_ON_ERROR)]);

        return $this->stockUser();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_the_routes_need_login_and_the_rights(): void
    {
        $article = (string) Str::uuid7();
        $this->getJson('/api/purchasing/attention')->assertUnauthorized();
        $this->getJson("/api/purchasing/articles/{$article}/incoming")->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/purchasing/attention')->assertForbidden();
        $this->getJson("/api/purchasing/articles/{$article}/incoming")->assertForbidden();
        // Voorraad alone does not open the screens of the app.
        $this->stockUser();
        $this->getJson('/api/purchasing/attention')->assertForbidden();
        $this->getJson("/api/purchasing/articles/{$article}/incoming")->assertForbidden();
    }

    public function test_late_and_unconfirmed_orders_and_containers_need_attention(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 09:00:00', 'Europe/Amsterdam'));
        $this->appUser();
        $this->fakeStock();
        $supplier = $this->supplier('Irriplast');
        $article = $this->article('A-1');
        $late = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '5']]), 'id');
        $quiet = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '3']]), 'id');
        $fine = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '2']]), 'id');
        foreach ([$late, $quiet, $fine] as $id) {
            $this->postJson("/api/purchasing/orders/{$id}/place")->assertOk();
        }
        DB::table('purchase_orders')->where('id', $late)->update(['expected_on' => '2026-12-08', 'confirmed_on' => '2026-12-01', 'milestone' => 'bevestigd']);
        DB::table('purchase_orders')->where('id', $quiet)->update(['ordered_at' => '2026-12-01 10:00:00+00']);
        DB::table('purchase_orders')->where('id', $fine)->update(['confirmed_on' => '2026-12-09', 'milestone' => 'bevestigd', 'expected_on' => '2026-12-20']);
        $shipment = $this->text($this->postJson('/api/purchasing/shipments', [])->assertCreated(), 'id');
        DB::table('shipments')->where('id', $shipment)->update(['status' => 'aangekomen', 'arrival_on' => '2026-12-05', 'free_time_days' => 7, 'container_number' => 'MSKU1234567']);

        $answer = $this->getJson('/api/purchasing/attention')->assertOk();
        $attention = $answer->json('attention');
        $this->assertIsArray($attention);
        $kinds = array_column($attention, 'kind');
        $this->assertSame(['free_time', 'late', 'not_confirmed'], $kinds);
        $this->assertSame('Free time verloopt over 2 dagen', $answer->json('attention.0.title'));
        $meta = $answer->json('attention.0.meta');
        $this->assertIsString($meta);
        $this->assertStringContainsString('MSKU1234567', $meta);
        $this->assertSame($late, $answer->json('attention.1.order_id'));
        $this->assertSame($quiet, $answer->json('attention.2.order_id'));
        $this->assertStringNotContainsString('cents', (string) $answer->getContent());

        // Beheer > Instellingen > Mobiele app: with 1 day the free time (2 days left) no longer needs attention.
        app(Settings::class)->set('pwaAttentionDays', 1);
        $fewer = $this->getJson('/api/purchasing/attention')->assertOk()->json('attention');
        $this->assertIsArray($fewer);
        $this->assertSame(['late', 'not_confirmed'], array_column($fewer, 'kind'));
    }

    public function test_an_order_late_on_its_ready_date_is_not_pushed_out_by_its_later_arrival_date(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 09:00:00', 'Europe/Amsterdam'));
        $this->appUser();
        $this->fakeStock();
        $supplier = $this->supplier('Irriplast');
        $article = $this->article('A-1');
        $ids = [];
        for ($index = 0; $index < 21; $index++) {
            $id = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '1']]), 'id');
            $this->postJson("/api/purchasing/orders/{$id}/place")->assertOk();
            $ids[] = $id;
        }
        $readyLate = array_pop($ids);
        DB::table('purchase_orders')->whereIn('id', $ids)->update(['expected_on' => '2026-12-05', 'confirmed_on' => '2026-12-01', 'milestone' => 'bevestigd']);
        DB::table('purchase_orders')->where('id', $readyLate)->update(['expected_on' => '2026-12-20', 'ready_on' => '2026-12-01', 'confirmed_on' => '2026-12-01', 'milestone' => 'bevestigd']);

        $answer = $this->getJson('/api/purchasing/attention')->assertOk();
        $this->assertSame($readyLate, $answer->json('attention.0.order_id'));
        $this->assertSame('Zending te laat', $answer->json('attention.0.title'));
    }

    public function test_recent_conversations_and_what_is_on_the_way(): void
    {
        $this->appUser();
        $this->fakeStock();
        $supplier = $this->supplier('Irriplast');
        $article = $this->article('A-1');
        $id = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '5']]), 'id');
        $concept = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '9']]), 'id');
        $this->postJson("/api/purchasing/orders/{$id}/place")->assertOk();
        $this->postJson('/api/purchasing/conversations', ['supplier_id' => $supplier->id, 'purchase_order_id' => $id, 'topic' => 'afspraak', 'channel' => 'plakken', 'body' => 'Goods ready 18/12', 'occurred_at' => '2026-12-16T10:15:00+01:00'])->assertCreated();

        $this->getJson('/api/purchasing/attention')->assertOk()
            ->assertJsonPath('recent.0.supplier', 'Irriplast')
            ->assertJsonPath('recent.0.order_id', $id)
            ->assertJsonPath('recent.0.body', 'Goods ready 18/12');

        // Only the placed order is on the way; the concept is not.
        $this->getJson("/api/purchasing/articles/{$article}/incoming")->assertOk()
            ->assertJsonPath('open', '5')
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.id', $id);
        $this->assertNotSame($concept, $id);

        $this->getJson('/api/purchasing/articles/'.Str::uuid7().'/incoming')->assertNotFound();
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        // Conversations and orders of another organisation never show.
        DB::table('purchase_order_events')->update(['tenant_id' => $other->id]);
        $this->getJson('/api/purchasing/attention')->assertOk()->assertJsonCount(0, 'recent')->assertJsonCount(0, 'attention');
        DB::table('articles')->where('id', $article)->update(['tenant_id' => $other->id]);
        $this->getJson("/api/purchasing/articles/{$article}/incoming")->assertNotFound();
    }
}
