<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleDocument;
use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Accounts\ShopSession;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\MollieGateway;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\PaymentGateway;
use App\Domains\Webshop\StockAvailability;
use App\Domains\Webshop\Storefront\Models\ShopProductFeed;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\Concerns\WebshopOn;
use Tests\Support\ShopCustomerSession;
use Tests\TestCase;

/**
 * What the server-rendered shop needs besides prices and orders (ADR 0060): pictures and public PDFs of catalogue
 * articles, an order that stands when the confirmation mail fails, and the nightly clean-up of shop sessions.
 */
final class ShopMediaAndUpkeepTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFklEQVQImWM0TpvJwMDAxMDAwMDAAAAOHAE29GR5owAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->app->instance(OrderStock::class, new NoOrderStock);
        $this->app->instance(PaymentGateway::class, new MollieGateway('test_key'));
    }

    private function pdf(string $extra = ''): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog $extra>>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
    }

    private function withMedia(Article $article): string
    {
        $media = app(ArticleMedia::class);
        $this->assertNull($media->addImage($article, (string) base64_decode(self::PNG, true), 'foto.png'));
        $this->assertNull($media->addDocument($article, $this->pdf('/N 1'), 'blad.pdf'));
        $this->assertNull($media->addDocument($article, $this->pdf('/N 2'), 'intern.pdf'));
        $public = ArticleDocument::query()->where('article_id', $article->id)->where('name', 'blad.pdf')->value('id');
        $this->assertIsString($public);
        ArticleDocument::query()->whereKey($public)->update(['public' => true]);

        return $public;
    }

    public function test_catalogue_names_the_picture_hash_and_only_public_pdfs(): void
    {
        $article = $this->shopArticle('SPR-1', 1000);
        $public = $this->withMedia($article);
        $this->shopArticle('SPR-2', 1000);

        $hash = DB::table('article_images')->where('article_id', $article->id)->value('content_hash');
        $this->assertIsString($hash);
        // Ordered by name: SPR-1 first.
        $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk()
            ->assertJsonPath('articles.0.code', 'SPR-1')
            ->assertJsonPath('articles.0.image', $hash)
            ->assertJsonPath('articles.0.documents', [['id' => $public, 'name' => 'blad.pdf', 'size_bytes' => strlen($this->pdf('/N 1'))]])
            ->assertJsonPath('articles.1.image', null)
            ->assertJsonPath('articles.1.documents', []);
    }

    public function test_a_sub_article_shows_each_pdf_of_its_main_product_once_and_keeps_its_own(): void
    {
        $group = $this->shopArticle('SERIE', 1000, ['is_group' => true]);
        $sub = $this->shopArticle('SERIE-1', 1000, ['group_id' => $group->id]);
        $this->withMedia($group);
        // The same file was added to the sub-article by hand before, next to a PDF of its own.
        $this->withMedia($sub);
        $this->assertNull(app(ArticleMedia::class)->addDocument($sub, $this->pdf('/N 3'), 'eigen.pdf'));
        ArticleDocument::query()->where('name', 'eigen.pdf')->update(['public' => true]);

        $feed = $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk()
            ->assertJsonPath('articles.0.code', 'SERIE-1')->assertJsonCount(1, 'articles.0.documents')->assertJsonPath('articles.0.documents.0.name', 'eigen.pdf')
            ->assertJsonCount(1, 'groups.0.documents')->assertJsonPath('groups.0.documents.0.name', 'blad.pdf')->json();
        $this->assertIsArray($feed);
        /** @var array<string, mixed> $feed */
        $this->assertSame(['eigen.pdf', 'blad.pdf'], array_column(ShopProductFeed::of($feed)['details']['SERIE-1']['documents'] ?? [], 'name'));

        // An archived main product shows nothing in the shop: the sub-article then shows its own copy.
        $group->forceFill(['archived_at' => now()])->save();
        $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk()->assertJsonCount(0, 'groups')->assertJsonCount(2, 'articles.0.documents');
    }

    public function test_catalogue_gives_the_price_of_each_packaging_for_guests_and_business_customers(): void
    {
        $category = $this->category('Sproeiers');
        $this->categoryDiscount($category, 1000);
        $article = $this->shopArticle('P', 100, ['category_id' => $category->id]);
        $this->packaging($article, 'DOOS', 10);
        $this->packaging($article, 'PAL', 100, ['sale_price_cents' => 9000]);
        $this->packaging($article, 'ZAK', 5, ['audience' => 'zakelijk']);

        // Packagings ordered by factor: ZAK (5), DOOS (10), PAL (100). A stored category discount
        // counts nowhere (Melding: TAK-0469); a business-only packaging has no guest price.
        $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk()
            ->assertJsonPath('articles.0.packagings.0.code', 'ZAK')
            ->assertJsonPath('articles.0.packagings.0.price', null)
            ->assertJsonPath('articles.0.packagings.0.business', ['excl_cents' => 500, 'incl_cents' => 605])
            ->assertJsonPath('articles.0.packagings.1.price', ['excl_cents' => 1000, 'incl_cents' => 1210])
            ->assertJsonPath('articles.0.packagings.1.business', ['excl_cents' => 1000, 'incl_cents' => 1210])
            ->assertJsonPath('articles.0.packagings.2.price', ['excl_cents' => 9000, 'incl_cents' => 10890])
            ->assertJsonPath('articles.0.packagings.2.business', ['excl_cents' => 9000, 'incl_cents' => 10890]);
    }

    public function test_picture_and_public_pdf_only_for_catalogue_articles(): void
    {
        $article = $this->shopArticle('SPR-1', 1000);
        $public = $this->withMedia($article);
        $internal = ArticleDocument::query()->where('article_id', $article->id)->where('public', false)->value('id');
        $this->assertIsString($internal);
        $headers = $this->shopHeaders();

        $image = $this->get("/api/shop/articles/{$article->id}/image", $headers)->assertOk()->assertHeader('Content-Type', 'image/png');
        $etag = (string) $image->headers->get('ETag');
        $this->get("/api/shop/articles/{$article->id}/image", [...$headers, 'If-None-Match' => $etag])->assertStatus(304);

        $this->get("/api/shop/articles/{$article->id}/documents/{$public}", $headers)->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="blad.pdf"');
        $this->get("/api/shop/articles/{$article->id}/documents/{$internal}", $headers)->assertNotFound();
        $this->get('/api/shop/articles/'.Str::uuid()->toString().'/image', $headers)->assertNotFound();

        // An article that is not (or no longer) in the shop gives nothing, also when it has media.
        DB::table('shop_article_terms')->where('article_id', $article->id)->update(['published' => false]);
        $this->get("/api/shop/articles/{$article->id}/image", $headers)->assertNotFound();
        $this->get("/api/shop/articles/{$article->id}/documents/{$public}", $headers)->assertNotFound();
    }

    public function test_an_article_group_with_a_published_sub_item_shows_its_picture(): void
    {
        $group = new Article;
        $group->forceFill(['code' => 'GRP', 'name' => 'Groep', 'unit' => 'st', 'vat_rate' => 21, 'is_group' => true])->save();
        $media = app(ArticleMedia::class);
        $this->assertNull($media->addImage($group, (string) base64_decode(self::PNG, true), 'foto.png'));
        $headers = $this->shopHeaders();
        $this->get("/api/shop/articles/{$group->id}/image", $headers)->assertNotFound();

        $this->shopArticle('GRP.20', 1000, ['group_id' => $group->id]);
        $this->get("/api/shop/articles/{$group->id}/image", $headers)->assertOk();
    }

    public function test_a_failing_confirmation_mail_leaves_the_order_and_the_payment_standing(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $settings = app(Settings::class);
        $settings->set('shopPublicUrl', 'https://shop.test/');
        $settings->set('mailGraphTenantId', 'tuin.example');
        $settings->set('mailGraphClientId', '0193a1c2-7d4e-7f00-8a00-00000000c009');
        $settings->set('mailSender', 'winkel@example.nl');
        $settings->set('mailGraphSecret', 'geheim-van-graph');
        Mail::shouldReceive('to')->andThrow(new RuntimeException('Graph is down'));
        $log = Log::spy();

        $customer = $this->customer();
        $response = $this->postJson('/api/shop/orders', [
            'customer_id' => $customer->id,
            'name' => 'Jan Tuin',
            'email' => 'jan@example.nl',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'form_ms' => 5000, 'shipping_method' => 'dpd',
            'shipping_excl_cents' => 595,
            'payment_method' => 'rekening',
            'lines' => [['code' => 'SPR-1', 'qty' => 1]],
        ], ShopCustomerSession::headers($this->shopHeaders(), $customer->id))->assertCreated();

        $this->assertSame(1, DB::table('web_orders')->where('id', $response->json('order.id'))->count());
        $this->assertSame(1, DB::table('web_order_lines')->count());
        $log->shouldHaveReceived('error')->with('Webshop confirmation not queued', Mockery::any())->once();
    }

    public function test_expired_and_idle_shop_sessions_are_pruned_by_the_nightly_task(): void
    {
        $user = User::factory()->create();
        $sessions = app(ShopSessions::class);
        $active = $sessions->start($user);
        $sessions->start($user);
        $sessions->start($user);
        $rows = ShopSession::query()->orderBy('created_at')->pluck('id')->all();
        ShopSession::query()->whereKey($rows[1])->update(['expires_at' => now()->subMinute()]);
        ShopSession::query()->whereKey($rows[2])->update(['last_used_at' => now()->subDays(ShopSessions::IDLE_DAYS + 1)]);

        $this->assertSame(2, $sessions->prune());
        $this->assertSame([$rows[0]], ShopSession::query()->pluck('id')->all());
        $this->assertStringStartsWith('sps_', $active);

        $events = collect(app(Schedule::class)->events())->filter(fn ($event): bool => $event->description === 'webshop:sessies-opruimen');
        $this->assertCount(1, $events);
    }
}
