<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Audit\AuditEntry;
use App\Domains\Stock\StockCostEntry;
use App\Domains\Stock\StockDirectory;
use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockMovement;
use App\Domains\Stock\StockReservation;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OrderRows;
use Tests\TestCase;

final class StockTest extends TestCase
{
    use OrderRows;
    use RefreshDatabase, StockTestHelpers;

    public function test_guest_gets_401(): void
    {
        $id = (string) Str::uuid7();

        $this->getJson('/api/stock')->assertUnauthorized();
        $this->getJson('/api/stock/movements')->assertUnauthorized();
        $this->getJson('/api/stock/reservations')->assertUnauthorized();
        $this->getJson("/api/stock/articles/{$id}")->assertUnauthorized();
        $this->putJson("/api/stock/articles/{$id}/settings", ['min_qty' => '1'])->assertUnauthorized();
        $this->putJson("/api/stock/articles/{$id}/layers/{$id}", ['unit_cost_cents' => 1])->assertUnauthorized();
        $this->postJson("/api/stock/articles/{$id}/movements", ['kind' => 'ontvangst', 'quantity' => '1'])->assertUnauthorized();
        $this->postJson('/api/stock/count-import', ['rows' => []])->assertUnauthorized();
    }

    public function test_user_without_voorraad_gets_403_also_for_an_unknown_id(): void
    {
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $id = (string) Str::uuid7();

        $this->getJson('/api/stock')->assertForbidden();
        $this->getJson('/api/stock/movements')->assertForbidden();
        $this->getJson('/api/stock/reservations')->assertForbidden();
        $this->getJson("/api/stock/articles/{$id}")->assertForbidden();
        $this->putJson("/api/stock/articles/{$id}/settings", ['min_qty' => '1'])->assertForbidden();
        $this->putJson("/api/stock/articles/{$id}/layers/{$id}", ['unit_cost_cents' => 1])->assertForbidden();
        $this->postJson("/api/stock/articles/{$id}/movements", ['kind' => 'ontvangst', 'quantity' => '1'])->assertForbidden();
        $this->postJson('/api/stock/count-import', ['rows' => []])->assertForbidden();
    }

    public function test_unknown_article_is_404(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $id = (string) Str::uuid7();

        $this->getJson("/api/stock/articles/{$id}")->assertNotFound();
        $this->putJson("/api/stock/articles/{$id}/settings", ['min_qty' => '1'])->assertNotFound();
        $this->postJson("/api/stock/articles/{$id}/movements", ['kind' => 'ontvangst', 'quantity' => '1'])->assertNotFound();
    }

    public function test_article_of_another_organisation_is_404(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $foreign = $this->article('VREEMD.1');
        DB::table('articles')->where('id', $foreign->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        $this->getJson("/api/stock/articles/{$foreign->id}")->assertNotFound();
        $this->putJson("/api/stock/articles/{$foreign->id}/settings", ['min_qty' => '1'])->assertNotFound();
        $this->postJson("/api/stock/articles/{$foreign->id}/movements", ['kind' => 'ontvangst', 'quantity' => '1'])->assertNotFound();
        $this->getJson('/api/stock?show=alle')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_invalid_movement_is_422(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article();
        $url = "/api/stock/articles/{$article->id}/movements";

        $this->postJson($url, ['kind' => 'verkoop', 'quantity' => '1'])->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->postJson($url, ['kind' => 'ontvangst', 'quantity' => '-1'])->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->postJson($url, ['kind' => 'ontvangst', 'quantity' => '1.12345'])->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->postJson($url, ['kind' => 'correctie', 'quantity' => '-2'])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->postJson($url, ['kind' => 'correctie', 'quantity' => '0', 'note' => 'Kapot'])->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->postJson($url, ['kind' => 'telling', 'quantity' => '3', 'unit_cost_cents' => 100])->assertUnprocessable()->assertJsonValidationErrors('unit_cost_cents');
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_receipt_correction_and_count_book_movements_and_layers(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $article = $this->article(costCents: 100);
        $url = "/api/stock/articles/{$article->id}/movements";

        $this->postJson($url, ['kind' => 'ontvangst', 'quantity' => '10', 'unit_cost_cents' => 150])
            ->assertCreated()->assertJsonPath('kind', 'ontvangst')->assertJsonPath('quantity', '10')->assertJsonPath('balance', '10')->assertJsonPath('code', 'KBI.20.12');
        $this->postJson($url, ['kind' => 'correctie', 'quantity' => '-2.5', 'note' => 'Kapot bij levering'])
            ->assertCreated()->assertJsonPath('balance', '7.5');
        $this->postJson($url, ['kind' => 'telling', 'quantity' => '7'])
            ->assertCreated()->assertJsonPath('quantity', '-0.5')->assertJsonPath('balance', '7');

        $this->assertSame(150, $article->refresh()->cost_price_cents);
        $layer = StockLayer::query()->where('article_id', $article->id)->sole();
        $this->assertSame(150, $layer->unit_cost_cents);
        $this->assertEquals(7, (float) $layer->remaining);
        $this->getJson("/api/stock/articles/{$article->id}")->assertOk()
            ->assertJsonPath('on_hand', '7')->assertJsonPath('value_cents', 1050)->assertJsonPath('value_complete', true)
            ->assertJsonCount(3, 'movements')->assertJsonCount(1, 'layers')->assertJsonPath('movements.0.kind', 'telling');
        $this->assertSame(3, AuditEntry::query()->where('event', 'stock.booked')->where('user_id', $user->id)->count());
    }

    public function test_a_shortage_is_allowed_and_an_archived_article_refuses_bookings(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $archived = $this->article('OUD.1', extra: ['archived_at' => now()]);

        $this->postJson("/api/stock/articles/{$article->id}/movements", ['kind' => 'correctie', 'quantity' => '-3', 'note' => 'Uitgeleend'])
            ->assertCreated()->assertJsonPath('balance', '-3');
        $this->postJson("/api/stock/articles/{$archived->id}/movements", ['kind' => 'ontvangst', 'quantity' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
    }

    public function test_list_with_kpis_and_toon_choices(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $full = $this->article('A.1', 200);
        $low = $this->article('B.1', null);
        $short = $this->article('C.1');
        $this->article('D.1');
        $this->receive($full, '5', 200);
        $this->receive($low, '1');
        $this->putJson("/api/stock/articles/{$low->id}/settings", ['min_qty' => '4', 'location' => 'B-02'])->assertOk()->assertJsonPath('location', 'B-02');
        $this->postJson("/api/stock/articles/{$short->id}/movements", ['kind' => 'correctie', 'quantity' => '-1', 'note' => 'Tekort'])->assertCreated();

        $this->getJson('/api/stock')->assertOk()->assertJsonPath('total', 4)
            ->assertJsonPath('kpis.in_stock', 2)->assertJsonPath('kpis.tracked', 4)->assertJsonPath('kpis.reserving_orders', 0)->assertJsonPath('kpis.below_minimum', 1)->assertJsonPath('kpis.shortage', 1)
            ->assertJsonPath('kpis.value_cents', 1000)->assertJsonPath('kpis.unknown_articles', 1)->assertJsonPath('kpis.unknown_quantity', '1');
        // The old list counted every active article in the tile, also those without stock management.
        $this->article('E.1', 100, ['stock_managed' => false]);
        $this->getJson('/api/stock')->assertOk()->assertJsonPath('kpis.tracked', 5);
        $this->getJson('/api/stock?show=met-voorraad')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/stock?show=onder-minimum')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.code', 'B.1')
            ->assertJsonPath('data.0.below_minimum', true)->assertJsonPath('data.0.location', 'B-02');
        $this->getJson('/api/stock?show=tekort')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.shortage', true);
        $this->getJson('/api/stock?q=c.1')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/stock?show=bijna')->assertUnprocessable()->assertJsonValidationErrors('show');

        // The "Toon" choices of the article list use the same stock subqueries.
        $this->getJson('/api/articles?stock=met-voorraad')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/articles?stock=onder-minimum')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.code', 'B.1');
        $this->getJson('/api/articles?stock=alles')->assertUnprocessable()->assertJsonValidationErrors('stock');
    }

    public function test_reservations_lower_the_available_stock(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $this->receive($article, '3');
        StockReservation::query()->create(['article_id' => $article->id, 'work_order_id' => $this->workOrderRow(), 'quantity' => '5']);

        $this->getJson('/api/stock/reservations')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.owner', 'werkorder')->assertJsonPath('data.0.quantity', '5');
        $this->getJson('/api/stock?show=tekort')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.available', '-2')->assertJsonPath('data.0.reserved', '5');
    }

    public function test_the_article_screen_gets_every_reservation_field(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $this->receive($article, '3');
        StockReservation::query()->create(['article_id' => $article->id, 'work_order_id' => $this->workOrderRow(), 'quantity' => '2']);

        // Strict models are on in tests: a missing attribute would be a 500 here (Melding: TAK-0109).
        $this->getJson('/api/stock/articles/'.$article->id)->assertOk()
            ->assertJsonPath('reservations.0.article_id', $article->id)->assertJsonPath('reservations.0.quantity', '2')
            ->assertJsonPath('reservations.0.updated_at', fn ($value) => is_string($value));
    }

    public function test_every_stock_article_gets_a_stock_line_also_without_any_stock_row_or_layer(): void
    {
        // Melding: TAK-0078: the figures and "Mutatie boeken" at the top of the article screen need this answer for every article.
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('ATN.PF230V13A');
        $this->assertSame(0, StockLevel::query()->where('article_id', $article->id)->count());

        $this->getJson('/api/stock/articles/'.$article->id)->assertOk()
            ->assertJsonPath('on_hand', '0')->assertJsonPath('stock_managed', true)->assertJsonPath('location', '')
            ->assertJsonPath('layers', [])->assertJsonPath('reservations', []);
        $this->receive($article, '4', 900);
        $this->getJson('/api/stock/articles/'.$article->id)->assertOk()->assertJsonPath('on_hand', '4');
    }

    public function test_available_gives_free_stock_per_article_in_whole_units(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $other = $this->article('ANDER.1');
        $this->receive($article, '7.5');
        StockReservation::query()->create(['article_id' => $article->id, 'work_order_id' => $this->workOrderRow(), 'quantity' => '2']);
        $unknown = (string) Str::uuid7();

        $free = app(StockDirectory::class)->available([$article->id, $other->id, $unknown]);

        $this->assertSame([$article->id => 5, $other->id => 0, $unknown => 0], $free);
        $this->assertSame([], app(StockDirectory::class)->available([]));
        $this->assertSame([$article->id => 5], app(StockAvailability::class)->available([$article->id]));
    }

    public function test_movement_log_filters_on_kind_and_article(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $first = $this->article('A.1');
        $second = $this->article('B.1');
        $this->receive($first, '2');
        $this->receive($second, '4');
        $this->postJson("/api/stock/articles/{$second->id}/movements", ['kind' => 'telling', 'quantity' => '3'])->assertCreated();

        $this->getJson('/api/stock/movements')->assertOk()->assertJsonPath('total', 3)->assertJsonPath('data.0.kind', 'telling');
        $this->getJson('/api/stock/movements?kind=ontvangst')->assertOk()->assertJsonPath('total', 2);
        $this->getJson("/api/stock/movements?article={$first->id}")->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.code', 'A.1');
        $this->getJson('/api/stock/movements?from=2026-13-01')->assertUnprocessable()->assertJsonValidationErrors('from');
    }

    public function test_settings_are_validated_and_audited(): void
    {
        $user = User::factory()->staff()->create();
        $this->actingAs($user);
        $article = $this->article();

        $this->putJson("/api/stock/articles/{$article->id}/settings", ['min_qty' => '-1'])->assertUnprocessable()->assertJsonValidationErrors('min_qty');
        $this->putJson("/api/stock/articles/{$article->id}/settings", ['min_qty' => '2.5', 'reorder_qty' => '10', 'location' => 'A-01'])
            ->assertOk()->assertJsonPath('min_qty', '2.5')->assertJsonPath('reorder_qty', '10');
        $this->assertSame('A-01', StockLevel::query()->where('article_id', $article->id)->value('location'));
        $this->assertTrue(AuditEntry::query()->where('event', 'stock.settings_updated')->where('user_id', $user->id)->exists());
    }

    public function test_an_unknown_price_of_a_layer_can_be_filled_in_and_follows_the_cost_of_what_was_issued(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('LAAG.1', 100);
        $this->postJson("/api/stock/articles/{$article->id}/movements", ['kind' => 'ontvangst', 'quantity' => '10'])->assertCreated();
        $layer = StockLayer::query()->where('article_id', $article->id)->sole();
        $layer->forceFill(['unit_cost_cents' => null])->save();
        $this->postJson("/api/stock/articles/{$article->id}/movements", ['kind' => 'correctie', 'quantity' => '-4', 'note' => 'test'])->assertCreated();
        $issue = StockCostEntry::query()->where('article_id', $article->id)->where('quantity', '<', 0)->sole();
        $this->assertNull($issue->unit_cost_cents);

        $this->putJson("/api/stock/articles/{$article->id}/layers/{$layer->id}", ['unit_cost_cents' => 275])->assertOk()->assertJsonPath('unit_cost_cents', 275);

        $this->assertSame(275, StockLayer::query()->findOrFail($layer->id)->unit_cost_cents);
        $this->assertSame(275, StockCostEntry::query()->findOrFail($issue->id)->unit_cost_cents);
        $this->getJson("/api/stock/articles/{$article->id}")->assertOk()->assertJsonPath('value_cents', 6 * 275);
        $this->assertTrue(AuditEntry::query()->where('event', 'stock.layer_cost_set')->exists());
        // A price that is there is fixed now: a receipt layer is refused.
        $this->putJson("/api/stock/articles/{$article->id}/layers/{$layer->id}", ['unit_cost_cents' => 300])->assertStatus(409)->assertJsonPath('code', 'layer_price_fixed');
        $this->assertSame(275, StockLayer::query()->findOrFail($layer->id)->unit_cost_cents);
    }

    public function test_the_price_of_the_opening_stock_can_be_corrected_but_a_receipt_price_cannot(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('LAAG.2', 100);
        $this->receive($article, '5', 100);
        $layer = StockLayer::query()->where('article_id', $article->id)->sole();
        $this->putJson("/api/stock/articles/{$article->id}/layers/{$layer->id}", ['unit_cost_cents' => 150])->assertStatus(409);
        $layer->forceFill(['source' => 'beginstand'])->save();
        $this->putJson("/api/stock/articles/{$article->id}/layers/{$layer->id}", ['unit_cost_cents' => 150])->assertOk();
        $this->assertSame(150, StockLayer::query()->findOrFail($layer->id)->unit_cost_cents);
    }

    public function test_layer_price_input_is_checked_and_a_layer_of_another_article_is_404(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('LAAG.3', 100);
        $other = $this->article('LAAG.4', 100);
        $this->receive($other, '5', 100);
        $layer = StockLayer::query()->where('article_id', $other->id)->sole();
        $layer->forceFill(['unit_cost_cents' => null])->save();

        $this->putJson("/api/stock/articles/{$article->id}/layers/{$layer->id}", ['unit_cost_cents' => 1])->assertNotFound();
        $this->putJson("/api/stock/articles/{$other->id}/layers/{$layer->id}", ['unit_cost_cents' => -1])->assertUnprocessable()->assertJsonValidationErrors(['unit_cost_cents']);
        $this->putJson("/api/stock/articles/{$other->id}/layers/{$layer->id}", [])->assertUnprocessable();
        $this->putJson("/api/stock/articles/{$other->id}/layers/".Str::uuid7()->toString(), ['unit_cost_cents' => 1])->assertNotFound();
    }

    public function test_the_same_client_key_books_a_movement_once(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('A.1');
        $url = "/api/stock/articles/{$article->id}/movements";
        $body = ['kind' => 'ontvangst', 'quantity' => '10', 'client_id' => (string) Str::uuid7()];

        $first = $this->postJson($url, $body)->assertCreated()->json('id');
        $this->postJson($url, $body)->assertCreated()->assertJsonPath('id', $first);
        $this->assertSame(1, StockMovement::query()->where('article_id', $article->id)->count());

        $this->postJson($url, [...$body, 'client_id' => (string) Str::uuid7()])->assertCreated()->assertJsonPath('balance', '20');
        $this->postJson($url, [...$body, 'client_id' => 'geen-uuid'])->assertUnprocessable()->assertJsonValidationErrors('client_id');
    }

    public function test_a_receipt_locks_all_its_articles_in_a_fixed_order_first(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $ids = [$this->article('A.1')->id, $this->article('B.1')->id];
        sort($ids);
        $locks = [];
        DB::listen(static function (QueryExecuted $query) use (&$locks, $ids): void {
            if (str_contains($query->sql, 'stock_levels') && str_contains($query->sql, 'for update')) {
                $locks[] = array_values(array_filter($query->bindings, static fn (mixed $value): bool => in_array($value, $ids, true)));
            }
        });

        app(StockLedger::class)->receive([
            ['article_id' => $ids[1], 'quantity' => '1', 'unit_cost_cents' => 100], ['article_id' => $ids[0], 'quantity' => '1', 'unit_cost_cents' => 100],
        ], 'inkooporder:TEST', null);

        $this->assertSame($ids, $locks[0]);
    }
}
