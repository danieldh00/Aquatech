<?php

namespace Tests\Feature\Domains\TestData;

use App\Domains\Articles\Article;
use App\Domains\Articles\Unit;
use App\Domains\Invoices\Invoice;
use App\Domains\Klanten\Customer;
use App\Domains\Quotes\Quote;
use App\Domains\Stock\StockLevel;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Domains\Webshop\Returns\Returns;
use App\Domains\Webshop\Returns\WebReturn;
use App\Domains\Webshop\Returns\WebReturnApproved;
use App\Domains\Webshop\Returns\WebReturnCompleted;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\PendingCommand;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * Test data for the development environment (ADR 0167): refused unless TESTDATA=aan, fills a recognisable set that
 * the real screens can work with, adds only what is missing, leaves accounts alone, and resets cleanly even after
 * testing added returns on top of it.
 */
final class FillTestDataTest extends TestCase
{
    use RefreshDatabase, WebshopOn;

    public function test_refused_unless_the_stack_switched_it_on(): void
    {
        config(['app.testdata' => false]);
        User::factory()->admin()->create();

        $this->command('testdata:vullen')->assertFailed();
        $this->assertSame(0, WebOrder::query()->count());
    }

    public function test_fills_once_and_leaves_accounts_alone(): void
    {
        Mail::fake();
        config(['app.testdata' => true]);
        $admin = User::factory()->admin()->create(['email' => 'beheer@example.com']);
        $password = $admin->password;

        $this->command('testdata:vullen')->assertSuccessful();
        $this->assertSame(3, Customer::query()->where('email', 'like', '%@example.test')->count());
        $this->assertSame(7, Article::query()->where('code', 'like', 'TEST-%')->count());
        $this->assertSame(9, WebOrder::query()->where('number', 'like', 'TEST-W-%')->count());
        $this->assertSame(3, WebReturn::query()->count());
        $this->assertSame(3, Quote::query()->where('number', 'like', 'TEST-O-%')->count());
        $this->assertSame(2, WorkOrder::query()->where('number', 'like', 'TEST-WO-%')->count());
        $this->assertSame(3, Invoice::query()->where('reference', 'TESTDATA')->count());
        $this->assertEquals(50, StockLevel::query()->whereIn('article_id', Article::query()->where('code', 'TEST-SPR-10')->select('id'))->value('on_hand'));

        $this->command('testdata:vullen')->expectsOutput('Testdata is compleet; niets toegevoegd.')->assertSuccessful();
        $this->assertSame(9, WebOrder::query()->count());
        $this->assertSame(1, User::query()->count());
        $this->assertSame($password, $admin->fresh()?->password);
        Mail::assertNothingOutgoing();
    }

    public function test_an_existing_test_article_gets_a_unit_from_the_list_so_it_can_be_saved(): void
    {
        config(['app.testdata' => true]);
        $this->actingAs(User::factory()->admin()->create());
        $this->command('testdata:vullen')->assertSuccessful();
        $this->assertSame(0, Article::query()->whereNotIn('unit', Unit::query()->select('name'))->count());
        // A set from before TAK-0415, next to an article of our own that the repair leaves alone.
        Article::query()->where('code', 'TEST-KOP-25')->update(['unit' => 'stuk']);
        $own = Article::query()->where('code', 'TEST-SPR-10')->sole()->replicate();
        $own->forceFill(['code' => 'EIGEN-1', 'unit' => 'stuk'])->save();

        $this->command('testdata:vullen')->assertSuccessful();

        $this->assertSame('st', Article::query()->where('code', 'TEST-KOP-25')->value('unit'));
        $this->assertSame('stuk', $own->fresh()?->unit);
    }

    public function test_the_return_screens_work_on_the_test_orders(): void
    {
        Event::fake([WebReturnCompleted::class, WebReturnApproved::class]);
        config(['app.testdata' => true]);
        $this->actingAs(User::factory()->admin()->create());
        $this->command('testdata:vullen')->assertSuccessful();

        $this->getJson('/api/webshop/returns?status=aangevraagd')->assertOk()->assertJsonPath('total', 1);
        $approved = WebReturn::query()->where('status', WebReturn::APPROVED)->sole();
        $this->getJson('/api/webshop/returns/'.$approved->id)->assertOk()->assertJsonPath('return.number', 'TEST-W-0006-R1');
        $this->postJson('/api/webshop/returns/'.$approved->id.'/complete', ['restock' => true])->assertOk()->assertJsonPath('return.status', 'afgerond');

        // Shipped two days ago without a return: inside the period. Shipped 30 days ago: outside it.
        // A business customer never asks for one in the shop, but staff can enter it (ADR 0173).
        $this->assertTrue(app(Returns::class)->eligibility(WebOrder::query()->where('number', 'TEST-W-0009')->sole())['open']);
        $business = WebOrder::query()->where('number', 'TEST-W-0004')->sole();
        $this->assertFalse(app(Returns::class)->eligibility($business)['open']);
        $this->assertCount(2, app(Returns::class)->enterable($business));
        $this->assertFalse(app(Returns::class)->eligibility(WebOrder::query()->where('number', 'TEST-W-0007')->sole())['open']);
    }

    public function test_reset_removes_the_set_and_what_was_built_on_it(): void
    {
        Event::fake([WebReturnCompleted::class, WebReturnApproved::class]);
        config(['app.testdata' => true]);
        $this->actingAs(User::factory()->admin()->create());
        $real = Customer::query()->forceCreate(['name' => 'Echte klant', 'email' => 'echt@example.com']);
        $this->command('testdata:vullen')->assertSuccessful();
        $approved = WebReturn::query()->where('status', WebReturn::APPROVED)->sole();
        $this->postJson('/api/webshop/returns/'.$approved->id.'/complete', ['restock' => true])->assertOk();

        // A real order on a test article: order lines point at articles with SET NULL, so the real line stays without
        // its article. Rows behind blocking keys (the stock movements of the test articles) go and are reported.
        $realOrder = WebOrder::query()->where('number', 'TEST-W-0001')->sole()->replicate();
        $realOrder->forceFill(['number' => 'WEB-2026-0001'])->save();
        $realLine = WebOrderLine::query()->where('code', 'TEST-SPR-10')->firstOrFail()->replicate();
        $realLine->forceFill(['web_order_id' => $realOrder->id])->save();

        $this->command('testdata:vullen --weg')->expectsOutputToContain('stock_movements:')->assertSuccessful();
        $this->assertNull(WebOrderLine::query()->findOrFail($realLine->id)->article_id);
        $this->assertSame(['WEB-2026-0001'], WebOrder::query()->pluck('number')->all());
        $this->assertSame(0, Article::query()->count());
        $this->assertSame(0, Invoice::query()->count());
        $this->assertSame(['echt@example.com'], Customer::query()->pluck('email')->all());
        $this->assertNotNull($real->fresh());

        $this->command('testdata:vullen --opnieuw')->assertSuccessful();
        $this->assertSame(9, WebOrder::query()->where('number', 'like', 'TEST-W-%')->count());
    }

    private function command(string $command): PendingCommand
    {
        $pending = $this->artisan($command);
        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }
}
