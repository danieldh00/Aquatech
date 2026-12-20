<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\StockAlerts\StockAlert;
use App\Domains\Webshop\StockAlerts\StockAlertMail;
use App\Domains\Webshop\StockAlerts\StockAlerts;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\TestCase;

/**
 * "Mail me when it is back": the shop asks, one mail follows when the article can be ordered again.
 */
final class StockAlertsTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    private function mailSettings(): void
    {
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'shop@example.nl']);
    }

    public function test_an_alert_is_stored_once_and_mailed_when_the_article_is_back(): void
    {
        Mail::fake();
        $this->mailSettings();
        $article = $this->shopArticle('SPR-9', 1000);
        $this->postJson('/api/shop/stock-alerts', ['code' => 'SPR-9', 'email' => 'Jan@Example.nl'], $this->shopHeaders())->assertNoContent();
        $this->postJson('/api/shop/stock-alerts', ['code' => 'SPR-9', 'email' => 'jan@example.nl'], $this->shopHeaders())->assertNoContent();
        $this->assertSame(1, StockAlert::query()->count());
        $this->assertSame('jan@example.nl', StockAlert::query()->value('email'));

        $this->assertSame(0, app(StockAlerts::class)->send());
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->receive($article, '3');

        $this->assertSame(1, app(StockAlerts::class)->send());
        Mail::assertQueued(StockAlertMail::class, 1);
        $this->assertSame(0, StockAlert::query()->count());
    }

    public function test_an_article_in_stock_unknown_or_asked_too_often_is_refused(): void
    {
        $article = $this->shopArticle('SPR-8', 1000);
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->receive($article, '3');
        $this->postJson('/api/shop/stock-alerts', ['code' => 'SPR-8', 'email' => 'jan@example.nl'], $this->shopHeaders())->assertStatus(409);
        $this->postJson('/api/shop/stock-alerts', ['code' => 'NOPE', 'email' => 'jan@example.nl'], $this->shopHeaders())->assertNotFound();
        $this->postJson('/api/shop/stock-alerts', ['code' => 'SPR-8', 'email' => 'geen-adres'], $this->shopHeaders())->assertUnprocessable();

        for ($index = 0; $index < StockAlerts::MAX_PER_EMAIL; $index++) {
            $this->shopArticle('OUT-'.$index, 100);
            $this->postJson('/api/shop/stock-alerts', ['code' => 'OUT-'.$index, 'email' => 'veel@example.nl'], $this->shopHeaders())->assertNoContent();
        }
        $this->shopArticle('OUT-X', 100);
        $this->postJson('/api/shop/stock-alerts', ['code' => 'OUT-X', 'email' => 'veel@example.nl'], $this->shopHeaders())->assertStatus(429);
    }

    public function test_many_old_alerts_for_sold_out_articles_never_hold_back_an_article_that_is_back(): void
    {
        Mail::fake();
        $this->mailSettings();
        $soldOut = $this->shopArticle('OUT-1', 100);
        $back = $this->shopArticle('BACK-1', 100);
        foreach (range(1, 250) as $index) {
            // The visitor limit of the old client-per-call setup: every 100 calls count as another visitor session.
            if ($index % 100 === 0) {
                $this->freshShopLimits();
            }
            $this->postJson('/api/shop/stock-alerts', ['code' => 'OUT-1', 'email' => 'oud'.$index.'@example.nl'], $this->shopHeaders())->assertNoContent();
        }
        $this->travel(1)->days();
        $this->postJson('/api/shop/stock-alerts', ['code' => 'BACK-1', 'email' => 'nieuw@example.nl'], $this->shopHeaders())->assertNoContent();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->receive($back, '3');

        $this->assertSame(1, app(StockAlerts::class)->send());
        Mail::assertQueued(StockAlertMail::class, fn (StockAlertMail $mail): bool => $mail->hasTo('nieuw@example.nl'));
        $this->assertSame(250, StockAlert::query()->where('article_id', $soldOut->id)->count());
    }

    public function test_an_old_alert_lapses(): void
    {
        $this->shopArticle('SPR-7', 1000);
        $this->postJson('/api/shop/stock-alerts', ['code' => 'SPR-7', 'email' => 'jan@example.nl'], $this->shopHeaders())->assertNoContent();
        $this->travel(StockAlerts::MAX_AGE_DAYS + 1)->days();
        app(StockAlerts::class)->send();
        $this->assertSame(0, StockAlert::query()->count());
    }
}
