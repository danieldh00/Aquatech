<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Purchasing\SupplierPrice;
use App\Domains\Purchasing\SupplierPriceList;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Reading a supplier price list: check first, then apply; the preferred supplier moves the article price, the sale
 * price follows the factor, a backup supplier never changes article prices.
 */
final class PriceListTest extends TestCase
{
    use PurchasingTestHelpers, RefreshDatabase;

    public function test_fields_are_listed(): void
    {
        $this->stockUser();

        $this->getJson('/api/purchasing/price-lists/fields')->assertOk()->assertJsonFragment(['key' => 'gross_price']);
    }

    public function test_wrong_input_is_refused_with_422(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $base = "/api/purchasing/price-lists/{$supplier->id}";

        $this->postJson("{$base}/preview", [])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson("{$base}/preview", ['headers' => ['Omschrijving'], 'rows' => [['Iets']]])->assertUnprocessable()->assertJsonValidationErrors('mapping');
        $this->postJson("{$base}/preview", ['headers' => ['Artikelcode'], 'rows' => [['A-1']]])->assertUnprocessable()->assertJsonValidationErrors('mapping');
        $this->postJson("{$base}/preview", ['headers' => ['Artikelcode', 'Inkoopprijs'], 'rows' => [['', '']]])->assertUnprocessable()->assertJsonValidationErrors('rows');
        $this->postJson("{$base}/preview", ['headers' => ['Artikelcode', 'Inkoopprijs'], 'rows' => [['A-1', '1']], 'discount_pct' => 120])
            ->assertUnprocessable()->assertJsonValidationErrors('discount_pct');
        $this->post("{$base}/preview", ['file' => UploadedFile::fake()->createWithContent('lijst.xlsx', 'code;prijs')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_preview_then_apply_moves_prices_of_the_preferred_supplier_only(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $rain = $this->supplier('Rain');
        $preferred = $this->article('A-1', ['price_mode' => 'factor', 'price_factor' => 2, 'cost_price_cents' => 1000, 'ean' => '8712345678906']);
        $backup = $this->article('B-2', ['price_mode' => 'factor', 'price_factor' => 2, 'cost_price_cents' => 500]);
        $fixed = $this->article('C-3', ['cost_price_cents' => 300, 'sale_price_cents' => 999]);
        $this->link($preferred, [[$bosta, 1000]]);
        $this->link($backup, [[$rain, 500], [$bosta, 600]]);
        $this->putJson("/api/articles/{$preferred}/suppliers", ['suppliers' => [
            ['supplier_id' => $bosta->id, 'supplier_sku' => 'BO-1', 'cost_price_cents' => 1000, 'order_qty' => 1, 'preferred' => true],
        ]])->assertOk();

        $table = [
            'headers' => ['Artikelnummer', 'EAN', 'Artikelcode', 'Brutoprijs', 'Omschrijving'],
            'rows' => [
                ['BO-1', '', '', '15,00', 'Sproeier'],
                ['', '', 'B-2', '10,00', 'Koppeling'],
                ['', '', 'C-3', '4,00', 'Vaste prijs'],
                ['ONBEKEND', '', '', '1,00', 'Nieuw bij leverancier'],
                ['', '', 'A-1', 'gratis', 'Kapotte prijs'],
                ['', '', 'A-1', '0,00', 'Nulprijs'],
            ],
            'discount_pct' => 20,
        ];

        $preview = $this->postJson("/api/purchasing/price-lists/{$bosta->id}/preview", $table)->assertOk()
            ->assertJsonPath('mapping.supplier_sku', 'Artikelnummer')
            ->assertJsonPath('mapping.gross_price', 'Brutoprijs')
            ->assertJsonPath('discount_pct', '20.00')
            ->assertJsonPath('counts.wijzigt', 2)
            ->assertJsonPath('counts.nieuw', 1)
            ->assertJsonPath('counts.onbekend', 1)
            ->assertJsonPath('counts.fout', 2)
            ->assertJsonPath('results.5.problems.0', 'Een prijs van 0 of lager wordt niet overgenomen.')
            // 15,00 - 20% = 12,00; factor 2.
            ->assertJsonPath('results.0.line', 2)
            ->assertJsonPath('results.0.new_cost_price_cents', 1200)
            ->assertJsonPath('results.0.new_sale_price_cents', 2400)
            // Bosta is a backup for B-2: the article keeps its prices.
            ->assertJsonPath('results.1.new_cost_price_cents', 500)
            ->assertJsonPath('results.1.new_sale_price_cents', null);
        $this->assertNotEmpty($preview->json('results.1.warnings'));
        // A gross price that becomes zero after the discount is refused as well.
        $this->postJson("/api/purchasing/price-lists/{$bosta->id}/preview", ['headers' => ['Artikelcode', 'Brutoprijs'], 'rows' => [['A-1', '0,01']], 'discount_pct' => 99.99])->assertOk()
            ->assertJsonPath('results.0.status', 'fout')
            ->assertJsonPath('results.0.problems.0', 'Een prijs van 0 of lager wordt niet overgenomen.');
        $this->assertSame(1000, Article::query()->findOrFail($preferred)->cost_price_cents);

        // Leave the fixed-price article out.
        $this->postJson("/api/purchasing/price-lists/{$bosta->id}/apply", [...$table, 'exclude' => [4], 'file_name' => 'bosta-2027.xlsx'])->assertOk()
            ->assertJsonPath('changed', 2)
            ->assertJsonPath('added', 0);

        $article = Article::query()->findOrFail($preferred);
        $this->assertSame(1200, $article->cost_price_cents);
        // The sale price waits for Overnemen (Melding: TAK-0165).
        $this->assertSame(2000, $article->sale_price_cents);
        $this->getJson("/api/articles/{$preferred}")->assertOk()->assertJsonPath('price.proposal.proposed_cents', 2400);
        $this->assertSame(500, Article::query()->findOrFail($backup)->cost_price_cents);
        $this->assertSame(300, Article::query()->findOrFail($fixed)->cost_price_cents);
        $this->assertSame(2, SupplierPrice::query()->count());
        $this->assertSame('bosta-2027.xlsx', SupplierPriceList::query()->value('file_name'));

        // The columns are remembered for the next list of this supplier.
        $this->postJson("/api/purchasing/price-lists/{$bosta->id}/preview", [
            'headers' => ['Brutoprijs', 'Artikelnummer'], 'rows' => [['15,00', 'BO-1']], 'discount_pct' => 20,
        ])->assertOk()->assertJsonPath('mapping.supplier_sku', 'Artikelnummer')->assertJsonPath('counts.ongewijzigd', 1);
    }

    public function test_a_column_with_the_code_of_the_manufacturer_never_fills_the_code_of_the_supplier(): void
    {
        $this->stockUser();
        $supplier = $this->supplier('Bosta');
        $article = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->link($article, [[$supplier, 1000]]);
        ArticleSupplier::query()->where('article_id', $article)->update(['supplier_sku' => 'BO-1']);
        $base = "/api/purchasing/price-lists/{$supplier->id}";
        $list = ['headers' => ['Artikelcode', 'Fabrikantcode', 'Inkoopprijs'], 'rows' => [['A-1', 'FAB-9', '11,00']]];
        // A list from before this rule remembered the column as the code of the supplier; choosing it does not work either.
        (new SupplierPriceList)->forceFill(['supplier_id' => $supplier->id, 'file_name' => 'oud.xlsx', 'effective_on' => '2026-12-01', 'mapping' => ['supplier_sku' => 'Fabrikantcode', 'code' => 'Artikelcode', 'cost_price' => 'Inkoopprijs']])->save();

        foreach ([[], ['mapping' => ['supplier_sku' => 'Fabrikantcode', 'code' => 'Artikelcode', 'cost_price' => 'Inkoopprijs']]] as $mapping) {
            $this->postJson("{$base}/preview", [...$list, ...$mapping])->assertOk()->assertJsonPath('ignores_manufacturer_code', true)
                ->assertJsonMissingPath('mapping.supplier_sku')->assertJsonPath('results.0.status', 'wijzigt')->assertJsonMissing(['label' => 'Leverancierscode']);
        }
        $this->postJson("{$base}/apply", $list)->assertOk()->assertJsonPath('changed', 1);
        $this->assertSame(['BO-1', 1100], array_values(ArticleSupplier::query()->where('article_id', $article)->firstOrFail()->only(['supplier_sku', 'cost_price_cents'])));

        // Once the column has the right name it is read, also with the remembered choices above: the old one and the one just stored.
        $renamed = ['headers' => ['Artikelcode', 'Leverancierscode', 'Inkoopprijs'], 'rows' => [['', 'BO-1', '12,00']]];
        $this->postJson("{$base}/preview", $renamed)->assertOk()->assertJsonPath('mapping.supplier_sku', 'Leverancierscode')->assertJsonPath('counts.wijzigt', 1);
        SupplierPriceList::query()->where('file_name', '!=', 'oud.xlsx')->delete();
        $this->postJson("{$base}/preview", $renamed)->assertOk()->assertJsonPath('mapping.supplier_sku', 'Leverancierscode')->assertJsonPath('counts.wijzigt', 1);

        $this->postJson("{$base}/preview", ['headers' => ['Fabrikantcode', 'Inkoopprijs'], 'rows' => [['BO-1', '12,00']]])->assertUnprocessable()
            ->assertJsonPath('errors.mapping.0', 'De kolom "Fabrikantcode" wordt niet gelezen als code van de leverancier. Staan er de codes van de leverancier in? Noem de kolom dan "Leverancierscode".');
        foreach (['Leverancierscode', 'Artikelnummer leverancier', 'Artikelcode leverancier', 'Art.nr. leverancier'] as $heading) {
            $this->postJson("{$base}/preview", ['headers' => [$heading, 'Fabrikantcode', 'Inkoopprijs'], 'rows' => [['BO-1', 'X', '12,00']]])->assertOk()
                ->assertJsonPath('mapping.supplier_sku', $heading)->assertJsonPath('ignores_manufacturer_code', false)->assertJsonPath('counts.wijzigt', 1);
        }
    }

    public function test_a_price_changed_by_hand_is_only_overwritten_on_request(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->link($article, [[$bosta, 1000]]);
        $list = fn (string $price): array => ['headers' => ['Artikelcode', 'Inkoopprijs'], 'rows' => [['A-1', $price]]];

        $this->postJson("/api/purchasing/price-lists/{$bosta->id}/apply", $list('11,00'))->assertOk()->assertJsonPath('changed', 1);
        $this->putJson("/api/articles/{$article}", $this->articleInput(['code' => 'A-1', 'name' => 'Artikel A-1', 'cost_price_cents' => 1150]))->assertOk();

        $this->postJson("/api/purchasing/price-lists/{$bosta->id}/preview", $list('12,00'))->assertOk()->assertJsonPath('results.0.manual', true);
        $this->postJson("/api/purchasing/price-lists/{$bosta->id}/apply", $list('12,00'))->assertOk()->assertJsonPath('changed', 0);
        $this->assertSame(1150, Article::query()->findOrFail($article)->cost_price_cents);
        $this->postJson("/api/purchasing/price-lists/{$bosta->id}/apply", [...$list('12,00'), 'overwrite' => [2]])->assertOk()->assertJsonPath('changed', 1);
        $this->assertSame(1200, Article::query()->findOrFail($article)->cost_price_cents);
    }

    public function test_an_excel_file_is_read_with_its_own_line_numbers(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->link($article, [[$bosta, 1000]]);
        $bytes = (new XlsxWriter)->build([['name' => 'Prijzen', 'header' => ['Artikelcode', 'Nettoprijs'], 'rows' => [['A-1', '9,50']]]]);
        $file = UploadedFile::fake()->createWithContent('bosta.xlsx', $bytes);

        $this->post("/api/purchasing/price-lists/{$bosta->id}/preview", ['file' => $file], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('results.0.line', 2)
            ->assertJsonPath('results.0.new_cost_price_cents', 950);
        $this->post("/api/purchasing/price-lists/{$bosta->id}/apply", ['file' => $file], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('changed', 1);
        $this->assertSame('bosta.xlsx', SupplierPriceList::query()->value('file_name'));
        $this->assertSame(950, Article::query()->findOrFail($article)->cost_price_cents);
    }

    public function test_a_price_as_text_with_a_thousands_point_is_refused_and_a_real_number_is_not(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        foreach (['A-1', 'A-2', 'A-3', 'A-4'] as $code) {
            $this->link($this->article($code, ['cost_price_cents' => 120000]), [[$bosta, 120000]]);
        }
        $bytes = (new XlsxWriter)->build([['name' => 'Lijst', 'header' => ['Artikelcode', 'Inkoopprijs'], 'rows' => [['A-1', '€ 1.250'], ['A-2', 1.125], ['A-3', '0.125'], ['A-4', '1250']]]]);

        $this->post("/api/purchasing/price-lists/{$bosta->id}/preview", ['file' => UploadedFile::fake()->createWithContent('lijst.xlsx', $bytes)], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('results.0.status', 'fout')->assertJsonPath('results.0.problems.0', 'De prijs "€ 1.250" kan twee dingen betekenen. Schrijf 1250,00 als je een duizendtal bedoelt, of gebruik een komma voor de centen.')
            ->assertJsonPath('results.1.new_cost_price_cents', 113)
            ->assertJsonPath('results.2.new_cost_price_cents', 13)
            ->assertJsonPath('results.3.new_cost_price_cents', 125000);

        $this->postJson("/api/purchasing/price-lists/{$bosta->id}/preview", ['headers' => ['Artikelcode', 'Brutoprijs'], 'rows' => [['A-1', '1.250'], ['A-2', 1.125]]])->assertOk()
            ->assertJsonPath('results.0.status', 'fout')->assertJsonPath('results.1.status', 'wijzigt');
    }

    public function test_a_list_of_up_to_five_thousand_rows_is_read(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $file = static fn (int $rows): UploadedFile => UploadedFile::fake()->createWithContent('lijst.xlsx', (new XlsxWriter)->build([[
            'name' => 'Lijst', 'header' => ['Artikelnummer', 'Inkoopprijs'], 'rows' => array_map(static fn (int $row): array => ['X-'.$row, 1.5], range(1, $rows)),
        ]]));

        $this->post("/api/purchasing/price-lists/{$bosta->id}/preview", ['file' => $file(1500)], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('counts.onbekend', 1500);
        $this->post("/api/purchasing/price-lists/{$bosta->id}/preview", ['file' => $file(5001)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('errors.file.0', 'Hoogstens 5000 regels per keer; splits het bestand.');
    }
}
