<?php

namespace Tests\Feature\Domains\Push;

use App\Domains\Push\AttentionPush;
use App\Domains\Push\Jobs\SendWebPush;
use App\Domains\Push\WebPushCrypto;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Domains\Purchasing\PurchasingTestHelpers;
use Tests\TestCase;

/**
 * "Aandacht nodig" by push (Melding: TAK-0146): the first round only remembers the list, a new item is announced once,
 * and the module part switched off stops it.
 */
final class AttentionPushTest extends TestCase
{
    use PurchasingTestHelpers, RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_new_attention_items_are_announced_once_and_the_first_run_only_remembers(): void
    {
        Queue::fake();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 09:00:00', 'Europe/Amsterdam'));
        $this->actingAs(User::factory()->admin()->create());
        $keys = WebPushCrypto::newKeyPair();
        $this->postJson('/api/push/subscriptions', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/inkoop', 'keys' => [
            'p256dh' => WebPushCrypto::base64UrlEncode($keys['public']), 'auth' => WebPushCrypto::base64UrlEncode(random_bytes(16)),
        ]])->assertCreated();
        $this->fakeStock();
        $supplier = $this->supplier('Irriplast');
        $article = $this->article('A-1');
        $late = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '5']]), 'id');
        $quiet = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '3']]), 'id');
        foreach ([$late, $quiet] as $id) {
            $this->postJson("/api/purchasing/orders/{$id}/place")->assertOk();
        }
        DB::table('purchase_orders')->where('id', $late)->update(['expected_on' => '2026-12-08', 'confirmed_on' => '2026-12-01', 'milestone' => 'bevestigd']);

        // The first round only remembers, the second finds nothing new.
        $this->assertSame([0, 0], [app(AttentionPush::class)->run(), app(AttentionPush::class)->run()]);
        Queue::assertNothingPushed();

        DB::table('purchase_orders')->where('id', $quiet)->update(['ordered_at' => '2026-12-01 10:00:00+00']);
        $this->assertSame(1, app(AttentionPush::class)->run());
        Queue::assertPushed(SendWebPush::class, fn (SendWebPush $job): bool => $job->message->url === '/inkooporders/'.$quiet
            && $job->message->title === 'Leverdatum nog niet bevestigd');
        $this->assertSame(0, app(AttentionPush::class)->run());

        $this->putJson('/api/admin/modules', ['flags' => ['pwa-push-aandacht' => false]])->assertOk();
        DB::table('purchase_orders')->where('id', $late)->update(['expected_on' => null, 'milestone' => 'besteld', 'confirmed_on' => null, 'ordered_at' => '2026-11-01 10:00:00+00']);
        $this->assertSame(0, app(AttentionPush::class)->run());
        Queue::assertPushed(SendWebPush::class, 1);
    }

    public function test_items_over_the_limit_of_one_round_follow_in_the_next_round(): void
    {
        Queue::fake();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 09:00:00', 'Europe/Amsterdam'));
        $this->actingAs(User::factory()->admin()->create());
        $keys = WebPushCrypto::newKeyPair();
        $this->postJson('/api/push/subscriptions', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/veel', 'keys' => [
            'p256dh' => WebPushCrypto::base64UrlEncode($keys['public']), 'auth' => WebPushCrypto::base64UrlEncode(random_bytes(16)),
        ]])->assertCreated();
        $this->fakeStock();
        $supplier = $this->supplier('Irriplast');
        $article = $this->article('A-1');
        $ids = [];
        for ($index = 0; $index < 7; $index++) {
            $ids[] = $id = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '1']]), 'id');
            $this->postJson("/api/purchasing/orders/{$id}/place")->assertOk();
        }
        $this->assertSame(0, app(AttentionPush::class)->run());

        DB::table('purchase_orders')->whereIn('id', $ids)->update(['ordered_at' => '2026-12-01 10:00:00+00']);
        $this->assertSame([5, 2, 0], [app(AttentionPush::class)->run(), app(AttentionPush::class)->run(), app(AttentionPush::class)->run()]);
        Queue::assertPushed(SendWebPush::class, 7);
    }
}
