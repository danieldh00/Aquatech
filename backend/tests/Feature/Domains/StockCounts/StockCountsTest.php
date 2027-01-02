<?php

namespace Tests\Feature\Domains\StockCounts;

use App\Domains\Articles\Article;
use App\Domains\Articles\Category;
use App\Domains\Audit\AuditEntry;
use App\Domains\Stock\WarehouseLocation;
use App\Domains\StockCounts\StockCount;
use App\Domains\StockCounts\StockCountLine;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\RecordsApiContract;
use Tests\TestCase;

final class StockCountsTest extends TestCase
{
    use RecordsApiContract, RefreshDatabase, StockTestHelpers;

    private const string PASSWORD = 'password';

    public function test_guest_gets_401(): void
    {
        $id = (string) Str::uuid7();

        $this->getJson('/api/stock-counts')->assertUnauthorized();
        $this->postJson('/api/stock-counts', [])->assertUnauthorized();
        $this->getJson("/api/stock-counts/{$id}")->assertUnauthorized();
        $this->postJson("/api/stock-counts/{$id}/close", [])->assertUnauthorized();
        $this->getJson('/api/stock-counts/open')->assertUnauthorized();
        $this->getJson("/api/stock-counts/{$id}/blind-lines?location=")->assertUnauthorized();
    }

    public function test_rights_are_checked_before_anything_else(): void
    {
        $id = (string) Str::uuid7();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/stock-counts')->assertForbidden();
        $this->postJson('/api/stock-counts', [])->assertForbidden();
        $this->getJson("/api/stock-counts/{$id}/lines")->assertForbidden();
        $this->postJson("/api/stock-counts/{$id}/close", [])->assertForbidden();
        $this->postJson("/api/stock-counts/{$id}/cancel")->assertForbidden();

        $this->actingAs(User::factory()->withRole('planner')->create());
        $this->getJson('/api/stock-counts/open')->assertForbidden();
        $this->getJson("/api/stock-counts/{$id}/blind-lines?location=")->assertForbidden();
        $this->postJson("/api/stock-counts/{$id}/blind-lines/{$id}/count", [])->assertForbidden();
    }

    public function test_unknown_count_and_line_are_404(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $id = (string) Str::uuid7();
        $this->getJson("/api/stock-counts/{$id}")->assertNotFound();
        $this->getJson("/api/stock-counts/{$id}/lines")->assertNotFound();
        $this->postJson("/api/stock-counts/{$id}/cancel")->assertNotFound();

        $count = $this->startCount();
        $this->postJson("/api/stock-counts/{$count}/lines/{$id}/count", ['quantity' => '1', 'client_id' => 'client-0001'])->assertNotFound();
    }

    public function test_count_of_another_organisation_is_404(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $count = $this->startCount();
        $line = $this->lineId($count);
        $other = Tenant::query()->create(['name' => 'Andere organisatie'])->id;
        DB::table('stock_count_lines')->where('count_id', $count)->update(['tenant_id' => $other]);
        DB::table('stock_counts')->where('id', $count)->update(['tenant_id' => $other]);

        $this->getJson("/api/stock-counts/{$count}")->assertNotFound();
        $this->getJson("/api/stock-counts/{$count}/lines")->assertNotFound();
        $this->postJson("/api/stock-counts/{$count}/lines/{$line}/count", ['quantity' => '1', 'client_id' => 'client-0001'])->assertNotFound();
        $this->postJson("/api/stock-counts/{$count}/close", ['password' => self::PASSWORD, 'open' => 'nul'])->assertNotFound();
        $this->getJson('/api/stock-counts')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_start_is_validated(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $this->article();

        $this->postJson('/api/stock-counts', ['kind' => 'week', 'reference_date' => '2026-01-01'])->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->postJson('/api/stock-counts', ['kind' => 'tussentijds', 'reference_date' => '2999-01-01'])->assertUnprocessable()->assertJsonValidationErrors('reference_date');
        $this->postJson('/api/stock-counts', ['kind' => 'jaar', 'reference_date' => '2026-01-01', 'locations' => ['A']])->assertUnprocessable()->assertJsonValidationErrors('locations');
    }

    public function test_only_one_count_runs_at_a_time(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $this->startCount();

        $this->postJson('/api/stock-counts', ['kind' => 'tussentijds', 'reference_date' => '2026-01-01'])->assertStatus(409)->assertJsonPath('code', 'count_open');
    }

    public function test_full_count_from_start_to_close(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $counted = $this->article('A.1', 100);
        $untouched = $this->article('B.1', 200);
        $this->receive($counted, '10', 100);
        $this->receive($untouched, '5', 200);

        $count = $this->startCount();
        $this->getJson("/api/stock-counts/{$count}")->assertOk()->assertJsonPath('status', 'tellen')->assertJsonPath('totals.lines', 2)->assertJsonPath('totals.open', 2);
        $line = $this->lineId($count, 'A.1');

        // A receipt during counting counts as "moved since", not as a difference (times are stored per second).
        $this->travel(1)->seconds();
        $this->receive($counted, '2', 100);
        $this->travel(1)->seconds();
        $this->postJson("/api/stock-counts/{$count}/lines/{$line}/count", ['quantity' => '11', 'client_id' => 'client-0001'])
            ->assertOk()->assertJsonPath('counted_qty', '11')->assertJsonPath('expected_at_count', '12')->assertJsonPath('difference', '-1')
            ->assertJsonPath('difference_cents', -100);
        // The same client key twice never counts twice.
        $this->postJson("/api/stock-counts/{$count}/lines/{$line}/count", ['quantity' => '99', 'client_id' => 'client-0001'])->assertOk()->assertJsonPath('counted_qty', '11');
        $this->getJson("/api/stock-counts/{$count}/lines?filter=verschillen")->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.code', 'A.1');
        $this->getJson("/api/stock-counts/{$count}/lines?filter=open")->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.code', 'B.1');

        $this->postJson("/api/stock-counts/{$count}/close", ['password' => 'fout-wachtwoord', 'open' => 'ongewijzigd'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson("/api/stock-counts/{$count}/close", ['password' => self::PASSWORD])->assertStatus(409)->assertJsonPath('code', 'open_lines');
        $this->postJson("/api/stock-counts/{$count}/close", ['password' => self::PASSWORD, 'open' => 'ongewijzigd'])
            ->assertOk()->assertJsonPath('status', 'afgesloten')->assertJsonPath('summary.totals.booked', 1);

        $this->getJson("/api/stock/articles/{$counted->id}")->assertOk()->assertJsonPath('on_hand', '11')->assertJsonPath('movements.0.kind', 'telling');
        $this->getJson("/api/stock/articles/{$untouched->id}")->assertOk()->assertJsonPath('on_hand', '5');
        $this->assertSame('ongewijzigd', StockCountLine::query()->where('count_id', $count)->where('code', 'B.1')->value('resolution'));
        $this->postJson("/api/stock-counts/{$count}/lines/{$line}/count", ['quantity' => '1', 'client_id' => 'client-0002'])->assertStatus(409)->assertJsonPath('code', 'closed');
        $this->assertTrue(AuditEntry::query()->where('event', 'stock_count.closed')->where('user_id', $user->id)->exists());
    }

    public function test_recount_above_the_threshold_must_be_resolved_before_closing(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('A.1', 100);
        $this->receive($article, '10', 100);
        $count = $this->startCount();
        $line = $this->lineId($count);
        $this->postJson("/api/stock-counts/{$count}/lines/{$line}/count", ['quantity' => '2', 'client_id' => 'client-0001'])->assertOk()->assertJsonPath('recount_needed', true);

        $this->postJson("/api/stock-counts/{$count}/recount", [])->assertUnprocessable()->assertJsonValidationErrors('line_ids');
        $this->postJson("/api/stock-counts/{$count}/recount", ['over_threshold' => true])->assertOk()->assertJsonPath('marked', 1);
        $this->postJson("/api/stock-counts/{$count}/close", ['password' => self::PASSWORD])->assertStatus(409)->assertJsonPath('code', 'recount_open');
        $this->postJson("/api/stock-counts/{$count}/close", ['password' => self::PASSWORD, 'accept_recounts' => true])->assertOk();
        $this->getJson("/api/stock/articles/{$article->id}")->assertOk()->assertJsonPath('on_hand', '2');
    }

    /** What the closing window says is exactly what closing with "Tellen als 0" books. */
    public function test_the_count_tells_what_counting_as_zero_writes_off(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach (range(1, 11) as $number) {
            $this->receive($this->article(sprintf('REK-%02d', $number), 100), (string) $number, 100);
        }
        $this->receive($this->article('DUUR', 5000), '1', 5000);
        $this->receive($this->article('GRATIS', null), '500');
        $this->receive($this->article('GETELD', 9000), '1', 9000);
        $moved = $this->article('BEWOGEN', 100);
        $this->receive($moved, '20', 100);
        $this->article('LEEG', 100);
        $count = $this->startCount();
        $this->travel(1)->minutes();
        $this->receive($moved, '5', 100);
        $this->postJson("/api/stock-counts/{$count}/lines/{$this->lineId($count, 'GETELD')}/count", ['quantity' => '1', 'client_id' => 'client-0001'])->assertOk();

        // 1 to 11 pieces at 1 euro, 1 at 50 euro, 20 + 5 at 1 euro and 500 without a price.
        $answer = $this->getJson("/api/stock-counts/{$count}")->assertOk()->assertJsonPath('write_off.lines', 14)->assertJsonPath('write_off.no_cost_lines', 1)
            ->assertJsonPath('write_off.value_cents', 6600 + 5000 + 2500)->assertJsonCount(10, 'write_off.largest')
            ->assertJsonPath('write_off.largest.0', ['code' => 'DUUR', 'name' => 'Artikel DUUR', 'unit' => 'st', 'quantity' => '1', 'value_cents' => 5000])
            ->assertJsonPath('write_off.largest.1.code', 'BEWOGEN')->assertJsonPath('write_off.largest.1.quantity', '25')->assertJsonPath('write_off.largest.2.code', 'REK-11');
        $value = $answer->json('write_off.value_cents');
        $this->assertIsInt($value);

        $this->postJson("/api/stock-counts/{$count}/close", ['password' => self::PASSWORD, 'open' => 'nul'])->assertOk()
            ->assertJsonPath('summary.totals.booked', 14)->assertJsonPath('summary.totals.booked_cents', -$value);
        $this->getJson("/api/stock-counts/{$count}")->assertOk()->assertJsonPath('write_off', ['lines' => 0, 'no_cost_lines' => 0, 'value_cents' => 0, 'largest' => []]);
    }

    public function test_without_the_right_on_purchase_prices_the_write_off_has_no_value_and_gives_no_order_away(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->receive($this->article('DUUR', 5000), '1', 5000);
        $this->receive($this->article('GOEDKOOP', 100), '30', 100);
        $count = $this->startCount();
        $this->actingAs(User::factory()->withRights('voorraad.inzien', 'voorraad.bewerken', 'voorraad.correctie')->create());
        $this->getJson("/api/stock-counts/{$count}")->assertOk()->assertJsonPath('write_off.lines', 2)->assertJsonMissingPath('write_off.value_cents')
            ->assertJsonPath('write_off.largest.0', ['code' => 'GOEDKOOP', 'name' => 'Artikel GOEDKOOP', 'unit' => 'st', 'quantity' => '30']);
    }

    public function test_cancel_books_nothing(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $this->receive($article, '3');
        $count = $this->startCount();

        $this->postJson("/api/stock-counts/{$count}/cancel")->assertOk()->assertJsonPath('status', 'geannuleerd');
        $this->postJson("/api/stock-counts/{$count}/cancel")->assertStatus(409);
        $this->assertSame(StockCount::CANCELLED, StockCount::query()->whereKey($count)->value('status'));
        $this->getJson("/api/stock/articles/{$article->id}")->assertOk()->assertJsonPath('on_hand', '3');
    }

    public function test_counter_counts_blind(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('A.1', 100);
        $this->receive($article, '10', 100);
        $this->putJson("/api/stock/articles/{$article->id}/settings", ['min_qty' => '0', 'location' => 'A-01'])->assertOk();
        $count = $this->startCount();
        $line = $this->lineId($count);

        $this->putJson("/api/articles/{$article->id}/packagings", ['packagings' => [['code' => 'ZAK', 'name' => 'Zak van 10', 'factor' => 10, 'audience' => 'iedereen', 'sale_price_cents' => 900]]])->assertOk();

        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/stock-counts/open')->assertOk()->assertJsonPath('data.id', $count)
            ->assertJsonPath('data.locations.0.location', 'A-01')->assertJsonPath('data.locations.0.open', 1)->assertJsonPath('data.locations.0.recount', 0);
        $lines = $this->getJson("/api/stock-counts/{$count}/blind-lines?location=A-01")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.packagings', [['name' => 'Zak van 10', 'factor' => 10]]);
        $this->assertBlind($lines);
        $answer = $this->postJson("/api/stock-counts/{$count}/blind-lines/{$line}/count", ['quantity' => '9', 'client_id' => 'scanner-0001'])
            ->assertOk()->assertJsonPath('counted_qty', '9')->assertJsonPath('status', 'geteld');
        $body = $answer->json();
        $this->assertIsArray($body);
        $this->assertArrayNotHasKey('difference', $body);
        $this->assertArrayNotHasKey('expected_qty', $body);
        $this->postJson("/api/stock-counts/{$count}/blind-lines/{$line}/count", ['quantity' => '-1', 'client_id' => 'scanner-0002'])
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
    }

    /**
     * Melding: TAK-0190. The number is the highest of the year + 1: a gap (a removed or imported count) is never filled
     * again, and two counts never get the same number.
     */
    public function test_count_number_follows_the_highest_number_and_is_never_reused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $year = now('Europe/Amsterdam')->year;
        foreach (['01', '03'] as $sequence) {
            StockCount::query()->create([
                'number' => 'VT'.$year.'-'.$sequence, 'kind' => 'tussentijds', 'status' => StockCount::CANCELLED,
                'reference_date' => now('Europe/Amsterdam')->toDateString(), 'reference_year' => $year, 'frozen_at' => now(),
                'locations' => [], 'threshold_cents' => 0, 'threshold_pct' => 0, 'note' => '', 'summary' => [],
                'created_by' => null, 'created_by_name' => '',
            ]);
        }

        $first = $this->startCount();
        $this->assertSame('VT'.$year.'-04', StockCount::query()->whereKey($first)->value('number'));
        $this->postJson("/api/stock-counts/{$first}/cancel")->assertOk();
        $second = $this->startCount();
        $this->assertSame('VT'.$year.'-05', StockCount::query()->whereKey($second)->value('number'));
    }

    public function test_an_interim_count_can_be_limited_to_categories_and_a_supplier(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $top = new Category;
        $top->forceFill(['name' => 'Beregening', 'level' => 1])->save();
        $child = new Category;
        $child->forceFill(['name' => 'Sproeiers', 'level' => 2, 'parent_id' => $top->id])->save();
        $this->article('A.1', 100, ['category_id' => $child->id]);
        $group = $this->article('A', null, ['is_group' => true, 'category_id' => $child->id]);
        $this->article('A.2', 100, ['group_id' => $group->id]);
        $this->article('B.1', 100);
        $date = now('Europe/Amsterdam')->toDateString();

        $this->postJson('/api/stock-counts', ['kind' => 'jaar', 'reference_date' => $date, 'categories' => [$top->id]])->assertUnprocessable()->assertJsonValidationErrors('categories');
        $this->postJson('/api/stock-counts', ['kind' => 'tussentijds', 'reference_date' => $date, 'categories' => [(string) Str::uuid7()]])->assertUnprocessable()->assertJsonValidationErrors('categories.0');

        $id = $this->postJson('/api/stock-counts', ['kind' => 'tussentijds', 'reference_date' => $date, 'categories' => [$top->id]])->assertCreated()->json('id');
        $this->assertIsString($id);
        $this->assertSame(['A.1', 'A.2'], StockCountLine::query()->withoutGlobalScopes()->where('count_id', $id)->orderBy('code')->pluck('code')->all());
    }

    private function startCount(): string
    {
        if (! Article::query()->exists()) {
            $this->article();
        }
        $response = $this->postJson('/api/stock-counts', ['kind' => 'tussentijds', 'reference_date' => now('Europe/Amsterdam')->toDateString()])->assertCreated();
        $id = $response->json('id');
        $this->assertIsString($id);

        return $id;
    }

    private function lineId(string $count, ?string $code = null): string
    {
        $query = StockCountLine::query()->withoutGlobalScopes()->where('count_id', $count);
        if ($code !== null) {
            $query->where('code', $code);
        }
        $id = $query->value('id');
        $this->assertIsString($id);

        return $id;
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function assertBlind(TestResponse $response): void
    {
        $data = $response->json('data');
        $this->assertIsArray($data);
        foreach ($data as $line) {
            $this->assertIsArray($line);
            foreach (['expected_qty', 'unit_cost_cents', 'difference', 'expected_at_count', 'value_before_cents'] as $hidden) {
                $this->assertArrayNotHasKey($hidden, $line);
            }
        }
    }

    public function test_contract_of_a_started_count(): void
    {
        $this->actingAs(User::factory()->admin()->create(['name' => 'Beheerder']));
        $this->article();

        $this->assertContract('stock-count-started', $this->postJson('/api/stock-counts', ['kind' => 'tussentijds', 'reference_date' => now('Europe/Amsterdam')->toDateString()])->assertCreated());
    }

    public function test_a_booking_right_after_the_start_counts_as_moved_since(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('A.1', 100);
        $this->receive($article, '10', 100);
        $count = $this->startCount();
        $this->receive($article, '2', 100);

        $this->postJson("/api/stock-counts/{$count}/lines/{$this->lineId($count)}/count", ['quantity' => '12', 'client_id' => 'client-0001'])
            ->assertOk()->assertJsonPath('expected_at_count', '12')->assertJsonPath('difference', '0');
    }

    public function test_an_older_count_that_arrives_later_never_replaces_a_newer_one(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->receive($this->article('A.1', 100), '10', 100);
        $count = $this->startCount();
        $path = "/api/stock-counts/{$count}/lines/{$this->lineId($count)}/count";
        $older = now()->addMinutes(5);
        $this->travel(30)->minutes();
        $this->postJson($path, ['quantity' => '9', 'client_id' => 'client-new1'])->assertOk()->assertJsonPath('counted_qty', '9');
        StockCountLine::query()->where('count_id', $count)->update(['status' => StockCountLine::RECOUNT]);
        $this->travel(30)->minutes();

        $this->postJson($path, ['quantity' => '4', 'client_id' => 'client-old1', 'counted_at' => $older->toIso8601String()])
            ->assertOk()->assertJsonPath('counted_qty', '9')->assertJsonPath('status', StockCountLine::RECOUNT);

        $this->assertSame(2, DB::table('stock_count_entries')->where('count_id', $count)->count());
    }

    public function test_locations_are_chosen_from_a_list_and_a_wrong_one_is_never_left_out_silently(): void
    {
        $this->getJson('/api/stock-counts/locations')->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/stock-counts/locations')->assertForbidden();

        $this->actingAs(User::factory()->staff()->create());
        $codes = ['A.1' => 'B-02', 'A.2' => 'A-01', 'A.3' => 'a-01', 'A.4' => '', 'A.5' => null];
        foreach ($codes as $code => $location) {
            $article = $this->article($code);
            if ($location !== null) {
                $this->putJson("/api/stock/articles/{$article->id}/settings", ['min_qty' => '0', 'location' => $location])->assertOk();
            }
        }
        // Walking order first: B-02 comes before A-01.
        foreach (['B-02', 'A-01'] as $position => $code) {
            (new WarehouseLocation)->forceFill(['code' => $code, 'position' => $position])->save();
        }
        $this->getJson('/api/stock-counts/locations')->assertOk()
            ->assertExactJson(['data' => [['location' => 'B-02', 'articles' => 1], ['location' => 'A-01', 'articles' => 2], ['location' => '', 'articles' => 2]]]);

        $input = ['kind' => 'tussentijds', 'reference_date' => now()->timezone('Europe/Amsterdam')->format('Y-m-d')];
        $this->postJson('/api/stock-counts', [...$input, 'locations' => ['A-01', 'C-99']])->assertConflict()->assertJsonPath('code', 'unknown_locations')
            ->assertJsonPath('message', 'Op deze locaties ligt geen artikel om te tellen: C-99. Kies de locaties opnieuw.');
        $this->assertSame(0, StockCount::query()->count());

        $this->postJson('/api/stock-counts', [...$input, 'locations' => ['A-01', '']])->assertCreated();
        $this->assertSame(['A.2', 'A.3', 'A.4', 'A.5'], StockCountLine::query()->orderBy('code')->pluck('code')->all());
        $this->assertSame(['A-01', ''], StockCount::query()->firstOrFail()->locations);
    }
}
