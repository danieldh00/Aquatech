<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\ArticlePackaging;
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
        $this->actingAs(User::factory()->withRole('installateur')->create());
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

    public function test_supplier_product_name_note_and_purchase_packs_are_saved_and_replaced(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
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
        $this->actingAs(User::factory()->withRole('installateur')->create());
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
        $this->actingAs(User::factory()->withRole('installateur')->create());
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

    public function test_a_group_has_no_suppliers_or_packagings(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => 'GRP']), 'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['S']]]]));

        $this->putJson("/api/articles/{$group}/suppliers", ['suppliers' => []])->assertUnprocessable()->assertJsonValidationErrors('suppliers');
        $this->putJson("/api/articles/{$group}/packagings", ['packagings' => []])->assertUnprocessable()->assertJsonValidationErrors('packagings');
    }
}
