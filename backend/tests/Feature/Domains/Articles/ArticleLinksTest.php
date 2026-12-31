<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\ArticlePackaging;
use App\Domains\Stock\StockLevel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Old numbers, suppliers and packagings of an article.
 */
final class ArticleLinksTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    public function test_aliases_are_unique_and_never_an_article_code(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $first = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1'])));
        $second = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'B-2'])));

        $this->putJson("/api/articles/{$first}/aliases", ['aliases' => ['1001', ' 1002 ']])->assertOk()->assertJsonCount(2, 'aliases');
        $this->putJson("/api/articles/{$second}/aliases", ['aliases' => ['1001']])->assertUnprocessable()->assertJsonValidationErrors('aliases');
        $this->putJson("/api/articles/{$second}/aliases", ['aliases' => ['a-1']])->assertUnprocessable()->assertJsonValidationErrors('aliases');
        $this->putJson("/api/articles/{$second}/aliases", ['aliases' => ['X', 'x']])->assertUnprocessable()->assertJsonValidationErrors('aliases');
        $this->putJson("/api/articles/{$second}/aliases", [])->assertUnprocessable()->assertJsonValidationErrors('aliases');
        // A new article cannot take an old number as its code.
        $this->postJson('/api/articles', $this->articleInput(['code' => '1002']))->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->putJson("/api/articles/{$first}/aliases", ['aliases' => []])->assertOk()->assertJsonCount(0, 'aliases');
    }

    public function test_supplier_lead_time_can_be_a_range_and_a_single_number_keeps_working(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput()));
        $bosta = $this->supplier('Bosta');
        $save = fn (array $lead) => $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [['supplier_id' => $bosta->id, ...$lead]]]);

        $save(['lead_days_min' => 50, 'lead_days' => 60])->assertOk()
            ->assertJsonPath('suppliers.0.lead_days_min', 50)->assertJsonPath('suppliers.0.lead_days', 60);
        $this->getJson("/api/articles/{$article}")->assertJsonPath('suppliers.0.lead_days_min', 50)->assertJsonPath('suppliers.0.lead_days', 60);
        // A single number: the lower bound equals the upper bound.
        $save(['lead_days' => 21])->assertOk()->assertJsonPath('suppliers.0.lead_days_min', 21)->assertJsonPath('suppliers.0.lead_days', 21);
        $save([])->assertOk()->assertJsonPath('suppliers.0.lead_days_min', null)->assertJsonPath('suppliers.0.lead_days', null);
        // Reversed range, lower bound without upper bound and out of range are refused.
        $save(['lead_days_min' => 60, 'lead_days' => 50])->assertUnprocessable()->assertJsonValidationErrors('suppliers');
        $save(['lead_days_min' => 5])->assertUnprocessable()->assertJsonValidationErrors('suppliers');
        $save(['lead_days_min' => 1, 'lead_days' => 400])->assertUnprocessable()->assertJsonValidationErrors('suppliers.0.lead_days');
    }

    public function test_supplier_product_name_note_and_purchase_packs_are_saved_and_replaced(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput()));
        $bosta = $this->supplier('Bosta');

        $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [[
            'supplier_id' => $bosta->id,
            'supplier_product_name' => ' PGP Ultra ',
            'supplier_note' => 'Graag Engels etiket',
            'packs' => [
                ['name' => 'Doos', 'qty' => 40, 'supplier_sku' => 'D-40', 'cost_price_cents' => 8000],
                ['name' => 'Zak', 'qty' => 10],
            ],
        ]]])->assertOk()
            ->assertJsonPath('suppliers.0.supplier_product_name', 'PGP Ultra')
            ->assertJsonPath('suppliers.0.supplier_note', 'Graag Engels etiket')
            ->assertJsonPath('suppliers.0.packs.0.name', 'Doos')
            ->assertJsonPath('suppliers.0.packs.0.cost_price_cents', 8000)
            ->assertJsonPath('suppliers.0.packs.1.supplier_sku', '')
            ->assertJsonPath('suppliers.0.packs.1.cost_price_cents', null);

        $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [['supplier_id' => $bosta->id, 'packs' => [['name' => 'Een', 'qty' => 1]]]]])
            ->assertUnprocessable()->assertJsonValidationErrors('suppliers.0.packs.0.qty');
        $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [['supplier_id' => $bosta->id]]])
            ->assertOk()->assertJsonPath('suppliers.0.supplier_product_name', '')->assertJsonCount(0, 'suppliers.0.packs');
    }

    public function test_suppliers_with_one_preferred(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput()));
        $bosta = $this->supplier('Bosta');
        $other = $this->supplier('Rain');

        $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [
            ['supplier_id' => $bosta->id, 'supplier_sku' => 'B-55', 'cost_price_cents' => 950, 'order_qty' => 10, 'preferred' => true],
            ['supplier_id' => $other->id, 'order_qty' => 1, 'preferred' => false],
        ]])->assertOk()
            ->assertJsonPath('suppliers.0.supplier_name', 'Bosta')
            ->assertJsonPath('suppliers.0.preferred', true)
            ->assertJsonPath('suppliers.1.supplier_sku', '');

        $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [
            ['supplier_id' => $bosta->id, 'preferred' => true],
            ['supplier_id' => $other->id, 'preferred' => true],
        ]])->assertUnprocessable()->assertJsonValidationErrors('suppliers');
        $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [['supplier_id' => $bosta->id], ['supplier_id' => $bosta->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors('suppliers.0.supplier_id');
        $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [['supplier_id' => '019b0000-0000-7000-8000-000000000000']]])
            ->assertUnprocessable()->assertJsonValidationErrors('suppliers');

        // A supplier with linked articles cannot be deleted, only archived.
        $this->deleteJson("/api/suppliers/{$bosta->id}")->assertUnprocessable()->assertJsonValidationErrors('supplier');
        $this->getJson("/api/articles?supplier={$bosta->id}")->assertOk()->assertJsonPath('total', 1);
    }

    public function test_packagings_derive_the_factor_of_nested_packagings(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput(['ean' => '8712345678906'])));

        $this->putJson("/api/articles/{$article}/packagings", ['packagings' => [
            ['code' => 'zak', 'name' => 'Zak van 10', 'factor' => 10, 'audience' => 'iedereen'],
            ['code' => 'DOOS', 'name' => 'Doos van 13 zakken', 'parent_code' => 'ZAK', 'parent_qty' => 13, 'audience' => 'zakelijk', 'ean' => '4006381333931'],
        ]])->assertOk()
            ->assertJsonPath('packagings.0.code', 'ZAK')
            ->assertJsonPath('packagings.1.factor', 130)
            ->assertJsonPath('packagings.1.parent_code', 'ZAK');
        $this->assertSame(2, ArticlePackaging::query()->count());

        $loop = [
            ['code' => 'A', 'name' => 'A', 'parent_code' => 'B', 'parent_qty' => 2, 'audience' => 'iedereen'],
            ['code' => 'B', 'name' => 'B', 'parent_code' => 'A', 'parent_qty' => 2, 'audience' => 'iedereen'],
        ];
        $this->putJson("/api/articles/{$article}/packagings", ['packagings' => $loop])->assertUnprocessable()->assertJsonValidationErrors('packagings');
        $this->putJson("/api/articles/{$article}/packagings", ['packagings' => [['code' => 'A', 'name' => 'A', 'audience' => 'iedereen']]])
            ->assertUnprocessable()->assertJsonValidationErrors('packagings');
        $this->putJson("/api/articles/{$article}/packagings", ['packagings' => [['code' => 'A', 'name' => 'A', 'factor' => 5, 'audience' => 'iedereen', 'ean' => '8712345678906']]])
            ->assertUnprocessable()->assertJsonValidationErrors('packagings');
        $this->putJson("/api/articles/{$article}/packagings", ['packagings' => [['code' => 'A', 'name' => 'A', 'factor' => 1, 'audience' => 'iedereen']]])
            ->assertUnprocessable()->assertJsonValidationErrors('packagings.0.factor');

        // The EAN of a packaging is taken for articles too.
        $this->postJson('/api/articles', $this->articleInput(['code' => 'X', 'ean' => '4006381333931']))->assertUnprocessable()->assertJsonValidationErrors('ean');
    }

    public function test_packagings_keep_their_prices_on_a_code_change_without_the_right_for_prices(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput()));
        $uri = "/api/articles/{$article}/packagings";
        $row = static fn (string $code, ?string $id = null, ?int $cents = null): array => [
            'id' => $id, 'code' => $code, 'name' => $code, 'factor' => 10, 'audience' => 'iedereen', 'sale_price_cents' => $cents, 'business_price_cents' => $cents,
        ];
        $box = $this->putJson($uri, ['packagings' => [$row('DOOS', null, 2500), $row('ZAK', null, 900)]])->assertOk()->json('packagings.0.id');
        $this->assertIsString($box);

        $this->actingAs(User::factory()->withRights('artikelen.inzien', 'artikelen.bewerken')->create());
        // The renamed box keeps its prices, a new packaging under the old code gets none, and a row without id matches on code.
        $this->putJson($uri, ['packagings' => [$row('DOOS', null, 1), $row('DOOS10', $box, 1), $row('ZAK', null, 1)]])->assertOk();
        $prices = static fn (): array => ArticlePackaging::query()->orderBy('sort')->get()
            ->map(static fn (ArticlePackaging $packaging): array => [$packaging->code, $packaging->sale_price_cents, $packaging->business_price_cents])->all();
        $this->assertSame([['DOOS', null, null], ['DOOS10', 2500, 2500], ['ZAK', 900, 900]], $prices());

        // An id from before another save falls back to the code.
        $this->putJson($uri, ['packagings' => [$row('DOOS10', $box)]])->assertOk();
        $this->assertSame([['DOOS10', 2500, 2500]], $prices());
        // Codes that are equal as numbers are still different codes.
        ArticlePackaging::query()->update(['code' => '010']);
        $this->putJson($uri, ['packagings' => [$row('10')]])->assertOk();
        $this->assertSame([['10', null, null]], $prices());
        $this->putJson($uri, ['packagings' => [$row('DOOS10', 'geen-uuid')]])->assertUnprocessable()->assertJsonValidationErrors('packagings.0.id');
    }

    public function test_packagings_show_derived_stock_and_cost_and_a_long_code_fits(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'ATN.PF230V13A', 'cost_price_cents' => 250])));
        $level = new StockLevel;
        $level->forceFill(['article_id' => $article, 'on_hand' => '1304.0000', 'min_qty' => '0.0000', 'location' => ''])->save();

        $response = $this->putJson("/api/articles/{$article}/packagings", ['packagings' => [
            ['code' => 'ATN.PF230V13A-ZAK', 'name' => 'Zak van 100', 'factor' => 100, 'audience' => 'iedereen'],
            ['code' => 'ATN.PF230V13A-D13', 'name' => 'Doos van 13 zakken', 'parent_code' => 'ATN.PF230V13A-ZAK', 'parent_qty' => 13, 'audience' => 'iedereen'],
        ]])->assertOk();

        // Stock is the base stock divided by the factor, rounded down; cost is the base cost times the factor.
        $response->assertJsonPath('packagings.0.stock', 13)->assertJsonPath('packagings.0.cost_price_cents', 25000)
            ->assertJsonPath('packagings.1.stock', 1)->assertJsonPath('packagings.1.cost_price_cents', 325000)
            ->assertJsonPath('stock_split.0.code', 'ATN.PF230V13A-D13')->assertJsonPath('stock_split.0.qty', 1)
            ->assertJsonCount(1, 'stock_split')
            ->assertJsonPath('stock_loose', 4);
    }

    public function test_the_stock_display_needs_days_for_nalevering_and_is_kept_when_left_out(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput()));

        $this->putJson("/api/articles/{$article}", $this->articleInput(['stock_display' => 'nalevering']))->assertUnprocessable()->assertJsonValidationErrors('stock_display_days');
        $this->putJson("/api/articles/{$article}", $this->articleInput(['stock_display' => 'bestaat niet']))->assertUnprocessable()->assertJsonValidationErrors('stock_display');
        $this->putJson("/api/articles/{$article}", $this->articleInput(['stock_display' => 'nalevering', 'stock_display_days' => 10]))
            ->assertOk()->assertJsonPath('stock_display', 'nalevering')->assertJsonPath('stock_display_days', 10)->assertJsonPath('stock_display_days_min', 10);
        // A range (Melding: TAK-0633), and one number again.
        $this->putJson("/api/articles/{$article}", $this->articleInput(['stock_display' => 'nalevering', 'stock_display_days' => 5, 'stock_display_days_min' => 10]))->assertUnprocessable()->assertJsonValidationErrors('stock_display_days_min');
        $this->putJson("/api/articles/{$article}", $this->articleInput(['stock_display' => 'nalevering', 'stock_display_days' => 10, 'stock_display_days_min' => 5]))
            ->assertOk()->assertJsonPath('stock_display_days', 10)->assertJsonPath('stock_display_days_min', 5);
        $this->putJson("/api/articles/{$article}", $this->articleInput(['stock_display' => 'nalevering', 'stock_display_days' => 10]))->assertOk()->assertJsonPath('stock_display_days_min', 10);
        // Left out: unchanged. Another status clears the days.
        $this->putJson("/api/articles/{$article}", $this->articleInput(['name' => 'Nieuwe naam']))->assertOk()->assertJsonPath('stock_display', 'nalevering');
        $this->putJson("/api/articles/{$article}", $this->articleInput(['stock_display' => 'op_voorraad', 'stock_display_days' => 10]))
            ->assertOk()->assertJsonPath('stock_display', 'op_voorraad')->assertJsonPath('stock_display_days', null);
        // The removed choices are refused (TAK-0156).
        foreach (['met_aantal', 'samengesteld'] as $removed) {
            $this->putJson("/api/articles/{$article}", $this->articleInput(['stock_display' => $removed]))->assertUnprocessable()->assertJsonValidationErrors('stock_display');
        }
    }

    public function test_a_group_has_no_suppliers_or_packagings(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => 'GRP']), 'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['S']]]]));

        $this->putJson("/api/articles/{$group}/suppliers", ['suppliers' => []])->assertUnprocessable()->assertJsonValidationErrors('suppliers');
        $this->putJson("/api/articles/{$group}/packagings", ['packagings' => []])->assertUnprocessable()->assertJsonValidationErrors('packagings');
    }
}
