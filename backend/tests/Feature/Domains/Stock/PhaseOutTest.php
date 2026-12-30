<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Articles\Article;
use App\Domains\Articles\Composition\ArticleComponent;
use App\Domains\Audit\AuditEntry;
use App\Domains\Stock\PhaseOut;
use App\Domains\Stock\StockLedger;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\Support\FakesPdok;
use Tests\TestCase;

/**
 * An article that is phased out (Melding: TAK-0589, ADR 0187): it goes to the archive when nothing is left to sell or to
 * deliver, comes back when there is stock again, and nobody can order or quote more than there is.
 */
final class PhaseOutTest extends TestCase
{
    use FakesPdok, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
    }

    /** @param  array<string, mixed>  $fields */
    private function ending(string $code, string $stock = '0', array $fields = []): Article
    {
        $article = $this->shopArticle($code, 1000, $fields);
        if ($stock !== '0') {
            $this->receive($article, $stock, 100);
        }
        $article->forceFill(['phase_out' => true])->save();

        return $article;
    }

    private function book(Article $article, string $quantity): void
    {
        $this->postJson("/api/stock/articles/{$article->id}/movements", ['kind' => 'correctie', 'quantity' => $quantity, 'note' => 'geteld'])->assertCreated();
    }

    private function archived(Article $article): bool
    {
        $article->refresh();
        $this->assertSame($article->archived_at !== null, $article->phase_out_archived, 'Only the app archived it.');

        return $article->archived_at !== null;
    }

    private function buyer(): string
    {
        return $this->customer('particulier', ['name' => 'Jan Tuin', 'email' => Str::random(8).'@example.nl', 'address' => "Dorpsstraat 1\n8071AA Nunspeet"])->id;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    private function sale(array $lines, ?string $customer = null): array
    {
        return ['customer_id' => $customer ?? $this->buyer(), 'shipping_method' => 'ophalen', 'source' => 'telefoon', 'send_confirmation' => false, 'lines' => $lines];
    }

    private function sell(string $code, int $quantity): string
    {
        $id = $this->postJson('/api/webshop/manual-orders', $this->sale([['code' => $code, 'qty' => $quantity]]))->assertCreated()->json('id');
        $this->assertIsString($id);

        return $id;
    }

    public function test_the_last_piece_archives_it_and_stock_that_returns_brings_it_back(): void
    {
        $article = $this->ending('SPR-1', '2');
        $normal = $this->shopArticle('SPR-2', 1000);
        $this->receive($normal, '1');

        $this->book($article, '-1');
        $this->assertFalse($this->archived($article));
        $this->book($article, '-1');
        $this->book($normal, '-1');
        $this->assertTrue($this->archived($article));
        $this->assertFalse($this->archived($normal));
        $this->assertEquals(['articles' => 'SPR-1', 'count' => 1], AuditEntry::query()->where('event', 'articles.phase_out_archived')->sole()->context);

        // A return or a count can be booked on it, and it is still phased out.
        $this->book($article, '1');
        $this->assertFalse($this->archived($article));
        $this->assertTrue($article->phase_out);
    }

    public function test_an_order_is_delivered_or_cancelled_first(): void
    {
        $article = $this->ending('SPR-1', '2');
        $order = $this->sell('SPR-1', 2);
        // Counted to zero while the order still waits: it stays until the order is done.
        $this->book($article, '-2');
        $this->assertFalse($this->archived($article));
        // Also when its reservation has passed.
        DB::table('stock_reservations')->delete();
        app(PhaseOut::class)->settle();
        $this->assertFalse($this->archived($article));

        $this->postJson("/api/webshop/orders/{$order}/cancel")->assertOk();
        $this->assertTrue($this->archived($article));
    }

    public function test_shipping_the_last_order_archives_it(): void
    {
        $article = $this->ending('SPR-1', '2');
        $order = $this->sell('SPR-1', 2);
        $line = $this->getJson("/api/webshop/orders/{$order}")->assertOk()->json('order.lines.0.id');
        $this->postJson("/api/orderpick/orders/{$order}/pick", ['lines' => [['line_id' => $line, 'qty' => 1]], 'shipment_count' => 0])->assertCreated();
        $this->assertFalse($this->archived($article));
        $this->postJson("/api/orderpick/orders/{$order}/pick", ['lines' => [['line_id' => $line, 'qty' => 1]], 'shipment_count' => 1])->assertCreated();
        $this->assertTrue($this->archived($article));
        $this->getJson("/api/webshop/orders/{$order}")->assertOk()->assertJsonPath('order.lines.0.code', 'SPR-1');
        $this->postJson('/api/webshop/order-entry/price', $this->sale([['code' => 'SPR-1', 'qty' => 1]]))->assertUnprocessable();
    }

    public function test_a_main_product_goes_with_its_last_sub_article_and_comes_back_with_the_first(): void
    {
        $group = $this->shopArticle('GRP', 1000, ['is_group' => true]);
        $red = $this->ending('GRP-R', '1', ['group_id' => $group->id]);
        $blue = $this->ending('GRP-B', '1', ['group_id' => $group->id]);

        $this->book($red, '-1');
        $this->assertTrue($this->archived($red));
        $this->assertFalse($this->archived($group));
        $this->book($blue, '-1');
        $this->assertTrue($this->archived($group));

        $this->book($red, '1');
        $this->assertFalse($this->archived($group));
        $this->assertFalse($this->archived($red));
        $this->assertTrue($this->archived($blue));

        // A group that somebody archived keeps its sub-articles in the archive.
        $this->postJson("/api/articles/{$group->id}/archive")->assertOk();
        $this->book($blue, '1');
        $this->assertNotNull($blue->refresh()->archived_at);
    }

    public function test_a_part_of_an_active_composed_product_stays_and_shows_on_the_dashboard(): void
    {
        $set = $this->shopArticle('SET', 5000);
        $part = $this->ending('DEEL', '1');
        (new ArticleComponent)->forceFill(['article_id' => $set->id, 'component_id' => $part->id, 'quantity' => '1', 'sort' => 1])->save();
        // The part is not bought again, so no more of the product can be sold than can be made.
        $this->postJson('/api/webshop/manual-orders', $this->sale([['code' => 'SET', 'qty' => 2]]))->assertConflict()->assertJsonPath('code', 'phase_out_short')->assertJsonPath('article', 'DEEL');
        $order = $this->sell('SET', 1);
        $this->postJson("/api/webshop/orders/{$order}/cancel")->assertOk();
        $this->book($part, '-1');
        $this->assertFalse($this->archived($part));

        $tasks = $this->getJson('/api/tasks')->assertOk()->getContent();
        $this->assertStringContainsString('uitlopend-onderdeel', (string) $tasks);
        $this->assertStringContainsString('/artikelen/overzicht?uitlopend=1', stripslashes((string) $tasks));
        $this->getJson("/api/articles/{$part->id}")->assertOk()->assertJsonPath('phase_out_facts.no_stock', true)->assertJsonPath('phase_out_facts.used_in', ['SET']);

        $this->postJson("/api/articles/{$set->id}/archive")->assertOk();
        $this->assertTrue($this->archived($part));
    }

    public function test_what_somebody_archived_never_comes_back_by_itself_and_restoring_makes_it_normal(): void
    {
        $byHand = $this->ending('HAND', '1');
        $this->postJson("/api/articles/{$byHand->id}/archive")->assertOk();
        app(PhaseOut::class)->settle();
        $byHand->refresh();
        $this->assertNotNull($byHand->archived_at);
        $this->assertFalse($byHand->phase_out_archived);
        // With stock it stays phased out after a restore.
        $this->postJson("/api/articles/{$byHand->id}/restore")->assertOk()->assertJsonPath('phase_out', true)->assertJsonPath('archived', false);

        $gone = $this->ending('WEG', '1');
        $this->book($gone, '-1');
        $this->assertTrue($this->archived($gone));
        $this->postJson("/api/articles/{$gone->id}/restore")->assertOk()->assertJsonPath('phase_out', false)->assertJsonPath('archived', false);
        app(PhaseOut::class)->settle();
        $this->assertFalse($this->archived($gone));
    }

    public function test_many_bookings_in_one_transaction_settle_once_and_a_rollback_changes_nothing(): void
    {
        $articles = array_map(fn (int $number): Article => $this->ending('SPR-'.$number, '1'), range(1, 3));
        $ledger = app(StockLedger::class);
        $runs = 0;
        DB::listen(static function (QueryExecuted $query) use (&$runs): void {
            $runs += str_contains($query->sql, 'skip locked') && str_contains($query->sql, 'stock_levels') ? 1 : 0;
        });
        DB::transaction(function () use ($articles, $ledger): void {
            foreach ($articles as $article) {
                $ledger->book($article->id, -10000, 'afboeking', 'test', '', null);
            }
        });
        foreach ($articles as $article) {
            $this->assertTrue($this->archived($article));
        }
        $this->assertSame(1, $runs);
        rescue(fn () => DB::transaction(function () use ($articles, $ledger): void {
            $ledger->book($articles[0]->id, 10000, 'ontvangst', 'test', '', null);
            throw new RuntimeException('Afgebroken');
        }), report: false);
        $this->assertTrue($this->archived($articles[0]));
    }

    public function test_another_organisation_is_never_touched(): void
    {
        $other = $this->ending('ANDER');
        DB::table('articles')->where('id', $other->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        app(PhaseOut::class)->settle();
        $this->assertNull(DB::table('articles')->where('id', $other->id)->value('archived_at'));
    }

    public function test_staff_never_order_more_than_there_is(): void
    {
        $this->ending('SPR-1', '2');
        $this->shopArticle('NORMAAL', 1000);
        $sale = $this->sale([['code' => 'SPR-1', 'qty' => 3], ['code' => 'NORMAAL', 'qty' => 3]]);
        $this->postJson('/api/webshop/order-entry/price', $sale)->assertOk()->assertJsonPath('lines.0.phase_out', true)->assertJsonPath('lines.0.available', 2)->assertJsonPath('lines.1.phase_out', false);
        $refused = $this->postJson('/api/webshop/manual-orders', $sale)->assertConflict()->assertJsonPath('code', 'phase_out_short');
        $this->assertStringContainsString('nog 2', (string) $refused->getContent());
        $this->assertSame(0, WebOrder::query()->count());

        $order = $this->sell('SPR-1', 2);
        $this->postJson('/api/webshop/manual-orders', $this->sale([['code' => 'SPR-1', 'qty' => 1]]))->assertConflict();
        // Changing the order: the two it has may stay, a third is refused.
        $line = $this->getJson("/api/webshop/orders/{$order}")->assertOk()->json('order.lines.0.id');
        $this->postJson("/api/webshop/orders/{$order}/changes", ['changes' => [['op' => 'qty', 'line_id' => $line, 'qty' => 3]]])->assertConflict()->assertJsonPath('code', 'phase_out_short');
        $this->postJson("/api/webshop/orders/{$order}/changes", ['changes' => [['op' => 'qty', 'line_id' => $line, 'qty' => 1]]])->assertOk();
    }

    public function test_a_quote_never_promises_more_than_there_is(): void
    {
        $article = $this->ending('SPR-1', '2');
        $this->packaging($article, 'DOOS', 2);
        $this->fakePdok();
        $line = ['article_id' => $article->id, 'code' => 'SPR-1', 'description' => 'Sproeier', 'quantity' => '3', 'unit' => 'st', 'unit_price_cents' => 1000, 'vat_rate' => 21, 'section' => 'materiaal'];
        $quote = static fn (array $extra): array => ['title' => 'Tuin', 'customer' => ['name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'address' => "Hoofdstraat 1\n8071 AB Nunspeet"], 'lines' => [[...$line, ...$extra]]];

        $this->postJson('/api/quotes', $quote([]))->assertUnprocessable()->assertJsonValidationErrors(['lines']);
        $this->postJson('/api/quotes', $quote(['article_id' => null, 'code' => 'SPR-1@DOOS', 'quantity' => '2']))->assertUnprocessable();
        $id = $this->postJson('/api/quotes', $quote(['quantity' => '2']))->assertCreated()->json('id');
        $this->assertIsString($id);

        // Sold to somebody else before the customer says yes: the yes stays, no order is made.
        $this->book($article, '-1');
        $this->postJson("/api/quotes/{$id}/status", ['status' => 'akkoord'])->assertOk();
        $this->assertSame(0, WebOrder::query()->count());
        $this->postJson("/api/quotes/{$id}/order")->assertConflict()->assertJsonPath('code', 'phase_out_short');
        $this->assertSame(0, WebOrder::query()->count());
    }

    public function test_a_quote_line_with_only_a_code_has_the_limit_too_once_the_article_is_archived(): void
    {
        $article = $this->ending('SPR-1', '2');
        $this->fakePdok();
        $id = $this->postJson('/api/quotes', ['title' => 'Tuin', 'customer' => ['name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'address' => "Hoofdstraat 1\n8071 AB Nunspeet"], 'lines' => [
            ['article_id' => null, 'code' => 'SPR-1', 'description' => 'Sproeier', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1000, 'vat_rate' => 21, 'section' => 'materiaal'],
        ]])->assertCreated()->json('id');
        $this->assertIsString($id);
        $this->book($article, '-2');
        $this->assertTrue($this->archived($article));
        $this->postJson("/api/quotes/{$id}/status", ['status' => 'akkoord'])->assertOk();
        $this->postJson("/api/quotes/{$id}/order")->assertConflict()->assertJsonPath('code', 'phase_out_short');
        $this->assertSame(0, WebOrder::query()->count());
    }

    public function test_the_material_inside_a_post_counts_too_also_when_sending(): void
    {
        $article = $this->ending('SPR-1', '3');
        $post = static fn (string $quantity): array => ['kind' => 'installatie', 'title' => 'Tuin', 'customer' => ['name' => 'Jan Tuin'], 'installation' => [], 'lines' => [['description' => 'Leidingwerk', 'quantity' => '1', 'unit_price_cents' => 0, 'vat_rate' => 21, 'section' => 'post', 'post' => [
            'kind' => 'materiaal_werk', 'parts' => [['kind' => 'artikel', 'article_id' => $article->id, 'code' => 'SPR-1', 'description' => 'Sproeier', 'quantity' => $quantity, 'unit' => 'st', 'unit_price_cents' => 1000]],
        ]]]];
        $this->postJson('/api/quotes', $post('4'))->assertUnprocessable()->assertJsonValidationErrors(['lines']);
        $id = $this->postJson('/api/quotes', $post('3'))->assertCreated()->json('id');
        $this->assertIsString($id);
        $this->book($article, '-1');
        $this->postJson("/api/quotes/{$id}/send", ['to' => 'jan@example.nl'])->assertConflict()->assertJsonPath('code', 'phase_out_short');
    }

    public function test_the_number_of_an_open_purchase_order_needs_the_right_for_purchasing(): void
    {
        $article = $this->ending('SPR-1', '3');
        $supplier = $this->postJson('/api/suppliers', ['name' => 'Leverancier', 'order_email' => 'inkoop@example.test', 'country' => 'NL', 'currency' => 'EUR', 'contacts' => []])->assertCreated()->json('id');
        $number = $this->postJson('/api/purchasing/orders', ['supplier_id' => $supplier, 'lines' => [['article_id' => $article->id, 'quantity' => '5', 'unit_cost_cents' => 500]]])->assertCreated()->json('number');
        $this->getJson("/api/articles/{$article->id}")->assertOk()->assertJsonPath('phase_out_facts.purchase_orders', [$number]);

        $this->actingAs(User::factory()->withRights('artikelen.inzien')->create());
        $this->getJson("/api/articles/{$article->id}")->assertOk()->assertJsonPath('phase_out_facts.purchase_orders', ['een inkooporder']);
    }

    public function test_the_tick_is_checked_and_archives_at_once_without_stock(): void
    {
        $category = $this->category('Sproeiers', $this->category('Beregening'));
        $input = ['code' => 'SPR-9', 'name' => 'Sproeier', 'unit' => 'st', 'vat_rate' => 21, 'price_mode' => 'vast', 'cost_price_cents' => 100, 'sale_price_cents' => 200, 'category_id' => $category->id];
        $id = $this->postJson('/api/articles', $input)->assertCreated()->assertJsonPath('phase_out', false)->json('id');
        $this->assertIsString($id);
        $this->putJson("/api/articles/{$id}", [...$input, 'stock_managed' => false, 'phase_out' => true])->assertUnprocessable()->assertJsonValidationErrors(['phase_out']);
        $this->putJson("/api/articles/{$id}", [...$input, 'phase_out' => true])->assertOk()->assertJsonPath('phase_out', true)->assertJsonPath('phase_out_archived', true)->assertJsonPath('archived', true);
        $this->getJson('/api/articles?phase_out=1&status=archief')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/articles?phase_out=1')->assertOk()->assertJsonPath('total', 0);
        // Unticking makes it a normal article again, out of the archive.
        $this->putJson("/api/articles/{$id}", [...$input, 'phase_out' => false])->assertOk()->assertJsonPath('phase_out', false)->assertJsonPath('archived', false);
    }

    public function test_bulk_ticks_a_selection_and_says_what_it_means(): void
    {
        $group = $this->shopArticle('GRP', 1000, ['is_group' => true]);
        $empty = $this->shopArticle('LEEG', 1000);
        $full = $this->shopArticle('VOL', 1000);
        $this->receive($full, '3');
        $body = ['action' => 'set', 'ids' => [$group->id, $empty->id, $full->id], 'phase_out' => true];
        $this->postJson('/api/articles/bulk', [...$body, 'preview' => true])->assertOk()->assertJsonPath('phase_out.no_stock', 1)->assertJsonPath('blocked.0.id', $group->id);
        $this->assertFalse($full->refresh()->phase_out);
        $this->postJson('/api/articles/bulk', $body)->assertOk()->assertJsonPath('done', 2);
        $this->assertTrue($this->archived($empty));
        $this->assertFalse($this->archived($full));
        $this->assertTrue($full->phase_out);
    }
}
