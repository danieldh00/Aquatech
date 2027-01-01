<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Brand;
use App\Domains\Articles\Category;
use App\Domains\Articles\Specifications\ArticleSpecValue;
use App\Domains\Articles\Specifications\CategorySpecAttribute;
use App\Domains\Articles\Specifications\SpecAttribute;
use App\Domains\Articles\Specifications\SpecValueFormat;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Spreadsheet\XlsxWriter;
use App\Support\Spreadsheet\ZipReader;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\ExcelSaved;
use Tests\TestCase;

/**
 * Technical specifications (Melding: TAK-0160): attributes in Beheer > Specificaties, inheritance down the category
 * tree, the grid on the article screen with "Gelijk voor alle varianten", and the Excel download and upload.
 */
final class SpecificationsTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /**
     * @param  list<string>  $choices
     */
    private function attribute(string $name, string $type, string $unit = '', array $choices = [], bool $multiple = false): SpecAttribute
    {
        return SpecAttribute::query()->create(['name' => $name, 'type' => $type, 'unit' => $unit, 'choices' => $choices, 'multiple' => $multiple]);
    }

    private function child(Category $parent, string $name): Category
    {
        $child = new Category;
        $child->forceFill(['name' => $name, 'level' => $parent->level + 1, 'parent_id' => $parent->id])->save();

        return $child;
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function article(string $code, ?Category $category, array $fields = []): Article
    {
        $article = new Article;
        $article->forceFill(['code' => $code, 'name' => 'Artikel '.$code, 'unit' => 'st', 'vat_rate' => 21, 'sale_price_cents' => 1000, 'category_id' => $category?->id, ...$fields])->save();

        return $article;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function link(Category $category, array $rows): void
    {
        $this->putJson("/api/articles/categories/{$category->id}/specs", ['rows' => $rows])->assertOk();
    }

    public function test_guest_gets_401_and_missing_rights_403(): void
    {
        $category = $this->category();
        $article = $this->article('A1', $category);
        $attribute = $this->attribute('Spanning', SpecAttribute::CHOICE, '', ['230 V']);

        $this->getJson('/api/articles/spec-attributes')->assertUnauthorized();
        $this->getJson("/api/articles/{$article->id}/specs")->assertUnauthorized();
        $this->getJson("/api/articles/specs/export?category_id={$category->id}")->assertUnauthorized();

        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/articles/spec-attributes')->assertForbidden();
        $this->getJson("/api/articles/{$article->id}/specs")->assertForbidden();
        $this->putJson("/api/articles/{$article->id}/specs", ['cells' => []])->assertForbidden();
        $this->getJson("/api/articles/categories/{$category->id}/specs")->assertForbidden();

        // Stock rights may fill values, but changing the attributes needs Volledig.
        $this->actingAs(User::factory()->withRights('artikelen.bewerken')->create());
        $this->getJson('/api/articles/spec-attributes')->assertOk();
        $this->postJson('/api/articles/spec-attributes', ['name' => 'X', 'type' => 'tekst'])->assertForbidden();
        $this->putJson("/api/articles/spec-attributes/{$attribute->id}", ['name' => 'X', 'type' => 'tekst'])->assertForbidden();
        $this->deleteJson("/api/articles/spec-attributes/{$attribute->id}")->assertForbidden();
        $this->putJson("/api/articles/categories/{$category->id}/specs", ['rows' => []])->assertForbidden();
    }

    public function test_unknown_ids_give_404(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $missing = '00000000-0000-4000-8000-000000000000';

        $this->getJson("/api/articles/{$missing}/specs")->assertNotFound();
        $this->getJson("/api/articles/categories/{$missing}/specs")->assertNotFound();
        $this->putJson("/api/articles/spec-attributes/{$missing}", ['name' => 'X', 'type' => 'tekst'])->assertNotFound();
    }

    public function test_ids_and_codes_of_another_organisation_are_invisible(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        $category = $this->foreign(new Category, $other->id, ['name' => 'Vreemde categorie', 'level' => 1]);
        $article = $this->foreign(new Article, $other->id, ['code' => 'VREEMD-1', 'name' => 'Vreemd', 'unit' => 'st', 'vat_rate' => 21, 'category_id' => $category->id]);
        $attribute = $this->foreign(new SpecAttribute, $other->id, ['name' => 'Spanning', 'type' => SpecAttribute::TEXT, 'unit' => '', 'choices' => [], 'multiple' => false]);
        $brand = $this->foreign(new Brand, $other->id, ['code' => 'VR', 'name' => 'Vreemd merk']);
        $supplier = $this->foreign(new Supplier, $other->id, ['name' => 'Vreemde leverancier']);

        $this->getJson("/api/articles/{$article->id}/specs")->assertNotFound();
        $this->putJson("/api/articles/{$article->id}/specs", ['cells' => [$article->id => [$attribute->id => 'x']]])->assertNotFound();
        $this->getJson("/api/articles/categories/{$category->id}/specs")->assertNotFound();
        $this->putJson("/api/articles/categories/{$category->id}/specs", ['rows' => []])->assertNotFound();
        $this->putJson("/api/articles/spec-attributes/{$attribute->id}", ['name' => 'X', 'type' => 'tekst'])->assertNotFound();
        $this->deleteJson("/api/articles/spec-attributes/{$attribute->id}")->assertNotFound();
        $this->getJson('/api/articles/spec-attributes')->assertOk()->assertJsonCount(0, 'attributes');
        $this->getJson("/api/articles/specs/export?category_id={$category->id}")->assertUnprocessable()->assertJsonValidationErrors('category_id');

        // A foreign attribute in a category set, and a foreign brand or supplier in the export filter, are refused.
        $own = $this->category();
        $this->putJson("/api/articles/categories/{$own->id}/specs", ['rows' => [['spec_attribute_id' => $attribute->id, 'position' => 0]]])
            ->assertUnprocessable()->assertJsonValidationErrors('rows.0.spec_attribute_id');
        $this->getJson("/api/articles/specs/export?category_id={$own->id}&brand_id={$brand->id}")->assertUnprocessable()->assertJsonValidationErrors('brand_id');
        $this->getJson("/api/articles/specs/export?category_id={$own->id}&supplier_id={$supplier->id}")->assertUnprocessable()->assertJsonValidationErrors('supplier_id');

        // Import by code never finds the other organisation's article.
        $file = UploadedFile::fake()->createWithContent('specificaties.xlsx', (new XlsxWriter)->build([['name' => 'Specificaties', 'header' => ['Artikelcode', 'Naam', 'Fabrikantcode', 'Spanning'], 'rows' => [['VREEMD-1', 'Vreemd', '', '230 V']]]]));
        $this->postJson('/api/articles/specs/import', ['file' => $file])->assertOk()->assertJsonPath('change_count', 0)->assertJsonPath('error_count', 1);
        $this->assertSame(0, ArticleSpecValue::query()->withoutGlobalScopes()->count());
    }

    public function test_admin_manages_attributes_and_changes_are_guarded_once_in_use(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/articles/spec-attributes', ['name' => 'Pomptype', 'type' => 'keuzelijst'])->assertUnprocessable()->assertJsonValidationErrors('choices');
        $this->postJson('/api/articles/spec-attributes', ['name' => 'X', 'type' => 'kleur'])->assertUnprocessable()->assertJsonValidationErrors('type');

        $id = $this->postJson('/api/articles/spec-attributes', [
            'name' => 'Pomptype', 'type' => 'keuzelijst', 'choices' => ['Beregeningspomp', 'Centrifugaalpomp', 'beregeningspomp', ''], 'multiple' => true,
        ])->assertCreated()->assertJsonPath('choices', ['Beregeningspomp', 'Centrifugaalpomp'])->assertJsonPath('multiple', true)->json('id');
        $this->assertIsString($id);
        $this->postJson('/api/articles/spec-attributes', ['name' => 'Vermogen', 'type' => 'getal', 'unit' => 'kW'])->assertCreated();
        // Same name with another unit is a separate attribute; the same name and unit is not.
        $this->postJson('/api/articles/spec-attributes', ['name' => 'Vermogen', 'type' => 'getal', 'unit' => 'pk'])->assertCreated();
        $this->postJson('/api/articles/spec-attributes', ['name' => 'vermogen', 'type' => 'getal', 'unit' => 'KW'])->assertUnprocessable()->assertJsonValidationErrors('name');

        $article = $this->article('P1', $this->category());
        ArticleSpecValue::query()->create(['article_id' => $article->id, 'spec_attribute_id' => $id, 'values' => ['Beregeningspomp', 'Centrifugaalpomp']]);

        $this->putJson("/api/articles/spec-attributes/{$id}", ['name' => 'Pomptype', 'type' => 'tekst'])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->putJson("/api/articles/spec-attributes/{$id}", ['name' => 'Pomptype', 'type' => 'keuzelijst', 'choices' => ['Beregeningspomp'], 'multiple' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('choices');
        $this->putJson("/api/articles/spec-attributes/{$id}", ['name' => 'Pomptype', 'type' => 'keuzelijst', 'choices' => ['Beregeningspomp', 'Centrifugaalpomp'], 'multiple' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('multiple');
        $this->putJson("/api/articles/spec-attributes/{$id}", ['name' => 'Soort pomp', 'type' => 'keuzelijst', 'choices' => ['Beregeningspomp', 'Centrifugaalpomp', 'Dompelpomp'], 'multiple' => true])
            ->assertOk()->assertJsonPath('name', 'Soort pomp');

        $this->getJson('/api/articles/spec-attributes')->assertOk()->assertJsonPath('attributes.0.name', 'Soort pomp')->assertJsonPath('attributes.0.articles', 1);

        $this->deleteJson("/api/articles/spec-attributes/{$id}")->assertNoContent();
        $this->assertSame(0, ArticleSpecValue::query()->count());
    }

    public function test_an_explanation_for_customers_is_optional_and_stays_when_it_is_not_sent(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->postJson('/api/articles/spec-attributes', ['name' => 'Opvoerhoogte', 'type' => 'getal', 'unit' => 'm'])->assertCreated()->assertJsonPath('customer_help', '')->json('id');
        $url = '/api/articles/spec-attributes/'.(is_string($id) ? $id : '');
        $fields = ['name' => 'Opvoerhoogte', 'type' => 'getal', 'unit' => 'm'];
        $this->putJson($url, [...$fields, 'customer_help' => str_repeat('a', 1001)])->assertUnprocessable()->assertJsonValidationErrors('customer_help');
        $this->putJson($url, [...$fields, 'customer_help' => " Hoe hoog de pomp perst.\n10 meter is 1 bar. "])->assertOk()->assertJsonPath('customer_help', "Hoe hoog de pomp perst.\n10 meter is 1 bar.");
        $this->putJson($url, $fields)->assertOk()->assertJsonPath('customer_help', "Hoe hoog de pomp perst.\n10 meter is 1 bar.");
        $this->putJson($url, [...$fields, 'customer_help' => ''])->assertOk()->assertJsonPath('customer_help', '');
    }

    /** Melding: TAK-0642. */
    public function test_search_hints_are_stored_per_attribute_and_only_sent_to_beheer(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->postJson('/api/articles/spec-attributes', ['name' => 'Stroom', 'type' => 'getal', 'unit' => 'A', 'search_hints' => " In, rated current.\nNiet: Imax. "])
            ->assertCreated()->assertJsonPath('search_hints', "In, rated current.\nNiet: Imax.")->json('id');
        $id = is_string($id) ? $id : '';
        $url = '/api/articles/spec-attributes/'.$id;
        $fields = ['name' => 'Stroom', 'type' => 'getal', 'unit' => 'A'];
        $this->putJson($url, [...$fields, 'search_hints' => str_repeat('a', 1001)])->assertUnprocessable()->assertJsonValidationErrors('search_hints');
        // Not sent by a screen from before this field: stays.
        $this->putJson($url, $fields)->assertOk()->assertJsonPath('search_hints', "In, rated current.\nNiet: Imax.");
        $this->getJson('/api/articles/spec-attributes')->assertOk()->assertJsonPath('attributes.0.search_hints', "In, rated current.\nNiet: Imax.");

        $category = $this->category('Bronpompen', 'Losse bronpompen');
        $this->link($category, [['spec_attribute_id' => $id, 'position' => 0]]);
        $article = $this->article('POMP-1', $category);
        $this->assertStringNotContainsString('Imax', (string) $this->getJson("/api/articles/{$article->id}/specs")->assertOk()->getContent());
        $this->putJson($url, [...$fields, 'search_hints' => ''])->assertOk()->assertJsonPath('search_hints', '');
    }

    public function test_subcategories_inherit_attributes_and_can_override_the_settings(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $motors = $this->category('Bronpompen', 'Losse bronpomp motoren');
        $fourInch = $this->child($motors, '4" motoren');
        $voltage = $this->attribute('Spanning', SpecAttribute::CHOICE, '', ['230 V', '400 V']);
        $power = $this->attribute('Vermogen', SpecAttribute::NUMBER, 'kW');
        $cooling = $this->attribute('Koeling', SpecAttribute::CHOICE, '', ['olie', 'water']);

        $this->link($motors, [
            ['spec_attribute_id' => $voltage->id, 'position' => 1, 'filter' => true, 'filter_position' => 1],
            ['spec_attribute_id' => $power->id, 'position' => 2, 'required' => true],
        ]);
        $this->putJson("/api/articles/categories/{$fourInch->id}/specs", ['rows' => [
            ['spec_attribute_id' => $power->id, 'position' => 2, 'filter' => true, 'filter_position' => 2, 'filter_mode' => 'steps'],
        ]])->assertUnprocessable()->assertJsonValidationErrors('rows.0.filter_step');
        $this->link($fourInch, [
            ['spec_attribute_id' => $power->id, 'position' => 2, 'filter' => true, 'filter_position' => 2, 'filter_mode' => 'steps', 'filter_step' => 0.5],
            ['spec_attribute_id' => $cooling->id, 'position' => 3],
        ]);

        $response = $this->getJson("/api/articles/categories/{$fourInch->id}/specs")->assertOk();
        $this->assertSame(['Spanning', 'Vermogen', 'Koeling'], array_column((array) $response->json('attributes'), 'name'));
        $response->assertJsonPath('attributes.0.own', false)->assertJsonPath('attributes.0.source_category_id', $motors->id)
            ->assertJsonPath('attributes.1.own', true)->assertJsonPath('attributes.1.filter', true)->assertJsonPath('attributes.1.filter_mode', 'steps')
            ->assertJsonPath('attributes.1.required', false);
        // The parent is unchanged.
        $this->getJson("/api/articles/categories/{$motors->id}/specs")->assertJsonPath('attributes.1.filter', false)->assertJsonPath('attributes.1.required', true);

        // Leaving out the own row makes the subcategory follow the parent again.
        $this->link($fourInch, []);
        $this->getJson("/api/articles/categories/{$fourInch->id}/specs")->assertJsonCount(2, 'attributes')->assertJsonPath('attributes.1.own', false);
    }

    public function test_grid_of_a_group_uses_the_group_value_as_default_and_checks_every_cell(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $category = $this->category('Bronpompen', 'Losse bronpomp motoren');
        $diameter = $this->attribute('Diameter', SpecAttribute::CHOICE, '', ['3"', '4"']);
        $power = $this->attribute('Vermogen', SpecAttribute::NUMBER, 'kW');
        $type = $this->attribute('Pomptype', SpecAttribute::CHOICE, '', ['Beregeningspomp', 'Centrifugaalpomp'], true);
        $rewind = $this->attribute('Herwikkelbaar', SpecAttribute::YES_NO);
        foreach ([$diameter, $power, $type, $rewind] as $position => $attribute) {
            $category->getConnection()->table('category_spec_attributes')->insert([
                'id' => (string) Str::uuid(), 'tenant_id' => $category->tenant_id, 'category_id' => $category->id,
                'spec_attribute_id' => $attribute->id, 'position' => $position, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $group = $this->article('FR', $category, ['is_group' => true, 'sale_price_cents' => null, 'options' => [['name' => 'Variant', 'values' => ['230V 0,37 kW', '230V 0,55 kW']]]]);
        $first = $this->article('835', $category, ['group_id' => $group->id, 'sub_values' => ['Variant' => '230V 0,37 kW']]);
        $second = $this->article('836', $category, ['group_id' => $group->id, 'sub_values' => ['Variant' => '230V 0,55 kW']]);

        $this->putJson("/api/articles/{$first->id}/specs", ['cells' => [
            $group->id => [$diameter->id => '4″'],
            $first->id => [$power->id => '0,37', $type->id => 'beregeningspomp; Centrifugaalpomp', $rewind->id => 'ja'],
            $second->id => [$power->id => 'veel'],
        ]])->assertUnprocessable()->assertJsonValidationErrors("cells.{$second->id}.{$power->id}");
        $this->assertSame(0, ArticleSpecValue::query()->count());

        $response = $this->putJson("/api/articles/{$first->id}/specs", ['cells' => [
            $group->id => [$diameter->id => '4″'],
            $first->id => [$power->id => '0,37', $type->id => 'beregeningspomp; Centrifugaalpomp', $rewind->id => 'ja'],
            $second->id => [$power->id => '0.550 kW'],
        ]])->assertOk()->assertJsonPath('changed', 5);
        $response->assertJsonPath('group.code', 'FR')->assertJsonPath("group.values.{$diameter->id}", ['4"'])
            ->assertJsonPath('rows.0.label', '230V 0,37 kW')
            ->assertJsonPath("rows.0.values.{$type->id}", ['Beregeningspomp', 'Centrifugaalpomp'])
            ->assertJsonPath("rows.0.values.{$rewind->id}", ['ja'])
            ->assertJsonPath("rows.1.values.{$power->id}", ['0.55']);

        // An empty cell removes the value; an attribute of another category is refused.
        $other = $this->attribute('Kleur', SpecAttribute::TEXT);
        $this->putJson("/api/articles/{$group->id}/specs", ['cells' => [$first->id => [$other->id => 'rood']]])->assertUnprocessable();
        $this->putJson("/api/articles/{$group->id}/specs", ['cells' => [$first->id => [$rewind->id => '']]])->assertOk()->assertJsonPath('changed', 1);
        $this->assertSame(4, ArticleSpecValue::query()->count());
    }

    public function test_excel_download_and_upload_update_only_existing_articles_after_confirmation(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $category = $this->category('Bronpompen', 'Losse bronpomp motoren');
        $sub = $this->child($category, '4" motoren');
        $voltage = $this->attribute('Spanning', SpecAttribute::CHOICE, '', ['230 V', '400 V']);
        $power = $this->attribute('Vermogen', SpecAttribute::NUMBER, 'kW');
        foreach ([$voltage, $power] as $position => $attribute) {
            $category->getConnection()->table('category_spec_attributes')->insert([
                'id' => (string) Str::uuid(), 'tenant_id' => $category->tenant_id, 'category_id' => $category->id,
                'spec_attribute_id' => $attribute->id, 'position' => $position, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $motor = $this->article('WC-5808', $sub);
        $this->article('WC-5809', $sub);
        $this->article('ELSE', $this->category('Overig', 'Rest'));
        ArticleSpecValue::query()->create(['article_id' => $motor->id, 'spec_attribute_id' => $voltage->id, 'values' => ['230 V']]);

        $this->getJson('/api/articles/specs/export')->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $download = $this->get("/api/articles/specs/export?category_id={$category->id}")->assertOk();
        $table = (new XlsxReader)->read((string) $download->getContent());
        $this->assertSame(['Artikelcode', 'Naam', 'Fabrikantcode', 'Spanning', 'Vermogen (kW)'], $table['headers']);
        $this->assertSame(['WC-5808', 'WC-5809'], array_map(static fn (array $row): string => $row['cells'][0], $table['rows']));
        $this->assertSame('230 V', $table['rows'][0]['cells'][3]);
        $this->assertStringContainsString('dataValidation', (string) (new ZipReader((string) $download->getContent()))->read('xl/worksheets/sheet1.xml'));

        $onlyEmpty = (new XlsxReader)->read((string) $this->get("/api/articles/specs/export?category_id={$category->id}&only_empty=1")->getContent());
        $this->assertCount(2, $onlyEmpty['rows']);

        $file = UploadedFile::fake()->createWithContent('specificaties.xlsx', (new XlsxWriter)->build([['name' => 'Specificaties', 'header' => $table['headers'], 'rows' => [
            ['WC-5808', 'Naam', '', '400 V', '0,37'],
            ['WC-5809', 'Naam', '', '', 'veel'],
            ['NIEUW-1', 'Nieuw', '', '230 V', '1'],
        ]]]));
        $preview = $this->postJson('/api/articles/specs/import', ['file' => $file])->assertOk()
            ->assertJsonPath('rows', 3)->assertJsonPath('change_count', 2)->assertJsonPath('error_count', 2);
        $preview->assertJsonPath('changes.0.code', 'WC-5808')->assertJsonPath('changes.0.old', '230 V')->assertJsonPath('changes.0.new', '400 V')
            ->assertJsonPath('changes.1.new', '0,37 kW');
        $this->assertSame(1, ArticleSpecValue::query()->count());

        $this->postJson('/api/articles/specs/import', ['file' => $file, 'apply' => true])->assertOk()->assertJsonPath('changed', 2);
        $this->assertSame(['400 V'], ArticleSpecValue::query()->where('article_id', $motor->id)->where('spec_attribute_id', $voltage->id)->value('values'));
        $this->assertFalse(Article::query()->where('code', 'NIEUW-1')->exists());
    }

    public function test_a_number_cell_keeps_its_decimals_and_typed_text_keeps_the_thousands(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $category = $this->category('Tanks', 'Druktanks');
        $volume = $this->attribute('Inhoud', SpecAttribute::NUMBER, 'l');
        $category->getConnection()->table('category_spec_attributes')->insert([
            'id' => (string) Str::uuid(), 'tenant_id' => $category->tenant_id, 'category_id' => $category->id,
            'spec_attribute_id' => $volume->id, 'position' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $tank = $this->article('TANK-1', $category);
        $this->article('TANK-2', $category);
        ArticleSpecValue::query()->create(['article_id' => $tank->id, 'spec_attribute_id' => $volume->id, 'values' => ['1.125']]);

        $download = (string) $this->get("/api/articles/specs/export?category_id={$category->id}")->assertOk()->getContent();
        $this->postJson('/api/articles/specs/import', ['file' => UploadedFile::fake()->createWithContent('specificaties.xlsx', $download)])->assertOk()
            ->assertJsonPath('change_count', 0)->assertJsonPath('error_count', 0);

        $typed = (new XlsxWriter)->build([['name' => 'Specificaties', 'header' => ['Artikelcode', 'Inhoud (l)'], 'rows' => [['TANK-1', 2.375], ['TANK-2', '1.125']]]]);
        $this->postJson('/api/articles/specs/import', ['file' => UploadedFile::fake()->createWithContent('specificaties.xlsx', $typed)])->assertOk()
            ->assertJsonPath('changes.0.new', '2,375 l')->assertJsonPath('changes.1.new', '1.125 l');
    }

    public function test_a_category_default_counts_for_every_article_without_an_own_value(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $pumps = $this->category('Pomp en techniek', 'Bronpompen');
        $complete = $this->child($pumps, 'Complete bronpompen');
        $impeller = $this->attribute('Materiaal waaiers', SpecAttribute::CHOICE, '', ['RVS', 'Polyamide'], true);
        $dryRun = $this->attribute('Droogloopbeveiliging', SpecAttribute::YES_NO);
        $outlet = $this->attribute('Persaansluiting', SpecAttribute::NUMBER, '"');
        $series = $this->attribute('Type / serie', SpecAttribute::TEXT);

        // Each default is checked like an own value; nothing is saved when one is wrong.
        $this->putJson("/api/articles/categories/{$pumps->id}/specs", ['rows' => [['spec_attribute_id' => $outlet->id, 'position' => 0, 'default' => 'veel']]])
            ->assertUnprocessable()->assertJsonPath('errors', ['rows.0.default' => ['Persaansluiting: Vul een getal in, bijvoorbeeld 0,37.']]);
        $this->assertSame(0, CategorySpecAttribute::query()->count());

        $this->link($pumps, [
            ['spec_attribute_id' => $impeller->id, 'position' => 0, 'default' => 'rvs; Polyamide'],
            ['spec_attribute_id' => $dryRun->id, 'position' => 1, 'default' => 'Nee'],
            ['spec_attribute_id' => $outlet->id, 'position' => 2, 'default' => '1,25'],
            ['spec_attribute_id' => $series->id, 'position' => 3, 'default' => ''],
        ]);
        // The subcategory has its own default for one, and for another only other settings: that default stays the parent's.
        $this->link($complete, [
            ['spec_attribute_id' => $dryRun->id, 'position' => 1, 'default' => 'ja'],
            ['spec_attribute_id' => $outlet->id, 'position' => 2, 'required' => true, 'default' => ''],
        ]);
        $this->getJson("/api/articles/categories/{$complete->id}/specs")->assertOk()
            ->assertJsonPath('attributes.0.own_default', [])->assertJsonPath('attributes.0.default_values', ['RVS', 'Polyamide'])
            ->assertJsonPath('attributes.1.own_default', ['ja'])->assertJsonPath('attributes.1.default_values', ['ja'])
            ->assertJsonPath('attributes.2.own_default', [])->assertJsonPath('attributes.2.default_values', ['1.25'])
            ->assertJsonPath('attributes.3.default_values', [])->assertJsonPath('attributes.1.filter', false);

        // A screen that does not know the field yet keeps the stored default.
        $this->link($complete, [['spec_attribute_id' => $dryRun->id, 'position' => 1, 'required' => true]]);
        $this->getJson("/api/articles/categories/{$complete->id}/specs")->assertJsonPath('attributes.1.own_default', ['ja'])->assertJsonPath('attributes.1.required', true);

        // The article shows it as inherited: nothing is stored on the article itself.
        $article = $this->article('BRON-1', $complete);
        $this->getJson("/api/articles/{$article->id}/specs")->assertOk()->assertJsonPath('attributes.1.default_values', ['ja'])->assertJsonPath('rows.0.values', []);
        $this->assertSame(0, ArticleSpecValue::query()->count());
    }

    public function test_an_attribute_with_a_default_keeps_its_type_and_choices(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $attribute = $this->attribute('Materiaal', SpecAttribute::CHOICE, '', ['RVS', 'Messing', 'Brons'], true);
        $this->link($this->category(), [['spec_attribute_id' => $attribute->id, 'position' => 0, 'default' => 'RVS; Messing']]);
        $url = "/api/articles/spec-attributes/{$attribute->id}";

        $this->getJson('/api/articles/spec-attributes')->assertOk()->assertJsonPath('attributes.0.defaults', 1)->assertJsonPath('attributes.0.articles', 0);
        $this->putJson($url, ['name' => 'Materiaal', 'type' => 'tekst'])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->putJson($url, ['name' => 'Materiaal', 'type' => 'keuzelijst', 'choices' => ['Messing', 'Brons'], 'multiple' => true])->assertUnprocessable()->assertJsonValidationErrors('choices');
        $this->putJson($url, ['name' => 'Materiaal', 'type' => 'keuzelijst', 'choices' => ['RVS', 'Messing'], 'multiple' => false])->assertUnprocessable()->assertJsonValidationErrors('multiple');
        $this->putJson($url, ['name' => 'Materiaal', 'type' => 'keuzelijst', 'choices' => ['RVS', 'Messing'], 'multiple' => true])->assertOk();
    }

    public function test_excel_shows_a_default_and_an_unchanged_upload_does_not_make_it_an_own_value(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $category = $this->category('Pomp en techniek', 'Bronpompen');
        $material = $this->attribute('Materiaal', SpecAttribute::CHOICE, '', ['RVS', 'Messing']);
        $power = $this->attribute('Vermogen', SpecAttribute::NUMBER, 'kW');
        $rows = [['spec_attribute_id' => $material->id, 'position' => 0, 'default' => 'RVS'], ['spec_attribute_id' => $power->id, 'position' => 1, 'default' => '1,5']];
        $this->link($category, $rows);
        $group = $this->article('GRP', $category, ['is_group' => true, 'sale_price_cents' => null]);
        $this->article('GRP-1', $category, ['group_id' => $group->id, 'sub_values' => ['Maat' => '1']]);
        $this->article('LOS', $category);
        ArticleSpecValue::query()->create(['article_id' => $group->id, 'spec_attribute_id' => $material->id, 'values' => ['Messing']]);

        $download = (string) $this->get("/api/articles/specs/export?category_id={$category->id}")->assertOk()->getContent();
        $cells = [];
        foreach ((new XlsxReader)->read($download)['rows'] as $row) {
            $cells[$row['cells'][0]] = [$row['cells'][3] ?? '', $row['cells'][4] ?? ''];
        }
        $this->assertSame([
            'GRP' => ['Messing', '1,5 kW (standaard categorie)'],
            'GRP-1' => ['', '1,5 kW (standaard categorie)'],
            'LOS' => ['RVS (standaard categorie)', '1,5 kW (standaard categorie)'],
        ], $cells);
        $this->assertCount(1, (new XlsxReader)->read((string) $this->get("/api/articles/specs/export?category_id={$category->id}&only_empty=1")->getContent())['rows'], 'Only the group row: no article misses a value.');

        $upload = fn (string $bytes): TestResponse => $this->postJson('/api/articles/specs/import', ['file' => UploadedFile::fake()->createWithContent('specificaties.xlsx', $bytes), 'apply' => false]);
        $upload($download)->assertOk()->assertJsonPath('change_count', 0)->assertJsonPath('error_count', 0);

        // Changed but the mark left in place: say so instead of skipping it silently.
        $edited = (new XlsxWriter)->build([['name' => 'Specificaties', 'header' => ['Artikelcode', 'Materiaal', 'Vermogen (kW)'], 'rows' => [['LOS', 'Messing (standaard categorie)', '2,2']]]]);
        $upload($edited)->assertOk()->assertJsonPath('change_count', 1)->assertJsonPath('changes.0.new', '2,2 kW')->assertJsonPath('error_count', 1);
    }

    /** A typed range and how it is stored and shown; an error is the key of its message (Melding: TAK-0640). */
    public function test_a_range_is_read_as_people_type_it(): void
    {
        $flow = ['type' => SpecAttribute::RANGE, 'unit' => 'liter per uur', 'choices' => [], 'multiple' => false];
        foreach ([
            ['1800-5400', ['1800', '5400'], '1.800 - 5.400 liter per uur', '1800-5400'],
            ['1800 - 5400', ['1800', '5400'], '1.800 - 5.400 liter per uur', '1800-5400'],
            ['1.800 tot 5.400 liter per uur', ['1800', '5400'], '1.800 - 5.400 liter per uur', '1800-5400'],
            ['1 800 – 5 400', ['1800', '5400'], '1.800 - 5.400 liter per uur', '1800-5400'],
            ['0,5-2,5', ['0.5', '2.5'], '0,5 - 2,5 liter per uur', '0,5-2,5'],
            ['-10 tot 40', ['-10', '40'], '-10 tot 40 liter per uur', '-10 tot 40'],
            ['-10--5', ['-10', '-5'], '-10 tot -5 liter per uur', '-10 tot -5'],
            ['5400', ['5400'], '5.400 liter per uur', '5400'],
            ['7-7', ['7'], '7 liter per uur', '7'],
            // The stored form: a point is a decimal point.
            [['1.125', '2.375'], ['1.125', '2.375'], '1,125 - 2,375 liter per uur', '1,125-2,375'],
            [['1.125'], ['1.125'], '1,125 liter per uur', '1,125'],
        ] as [$typed, $values, $shown, $cell]) {
            $label = json_encode($typed, JSON_THROW_ON_ERROR);
            $this->assertSame(['values' => $values], SpecValueFormat::parse($flow, $typed), $label);
            $this->assertSame([$shown, $cell], [SpecValueFormat::display($flow, $values), SpecValueFormat::cell($flow, $values)], $label);
            $this->assertSame(['values' => $values], SpecValueFormat::parse($flow, $cell), 'Downloaded and uploaded again: '.$label);
        }
        foreach (['5400-1800' => 'spec_range_order', 'veel' => 'spec_not_a_range', '1800-' => 'spec_not_a_range', '1-2-3' => 'spec_not_a_range', '1800; 5400' => 'spec_not_a_range', '1800 - 5400 m3/h' => 'spec_not_a_range'] as $typed => $error) {
            $this->assertSame(['error' => $error], SpecValueFormat::parse($flow, (string) $typed), (string) $typed);
        }
    }

    public function test_a_range_attribute_is_filled_in_on_the_screen_and_in_excel(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $category = $this->category('Bronpompen', 'Losse bronpompen');
        $this->postJson('/api/articles/spec-attributes', ['name' => 'Min - max debiet', 'type' => 'bereik', 'unit' => 'liter per uur'])->assertSuccessful();
        $id = SpecAttribute::query()->where('type', SpecAttribute::RANGE)->sole()->id;
        $this->link($category, [['spec_attribute_id' => $id, 'position' => 0, 'default' => '1000-2000']]);
        $pump = $this->article('POMP-1', $category);
        $this->article('POMP-2', $category);

        $this->putJson("/api/articles/{$pump->id}/specs", ['cells' => [$pump->id => [$id => '5400-1800']]])->assertUnprocessable()
            ->assertJsonPath('errors', ["cells.{$pump->id}.{$id}" => ['Het eerste getal is groter dan het tweede.']]);
        $this->assertSame(0, ArticleSpecValue::query()->count());
        $this->putJson("/api/articles/{$pump->id}/specs", ['cells' => [$pump->id => [$id => '1800 tot 5400']]])->assertOk()->assertJsonPath("rows.0.values.{$id}", ['1800', '5400']);

        $download = (string) $this->get("/api/articles/specs/export?category_id={$category->id}")->assertOk()->getContent();
        $table = (new XlsxReader)->read($download);
        $this->assertSame('Min - max debiet (liter per uur)', $table['headers'][3]);
        $this->assertSame(['1800-5400', '1.000 - 2.000 liter per uur (standaard categorie)'], array_map(static fn (array $row): string => $row['cells'][3] ?? '', $table['rows']));
        // The whole column has the format Text, so Excel leaves a typed 5-10 alone.
        $this->assertMatchesRegularExpression('/<col min="4" max="4"[^>]* style="2"/', (string) (new ZipReader($download))->read('xl/worksheets/sheet1.xml'));
        $upload = fn (string $bytes): TestResponse => $this->postJson('/api/articles/specs/import', ['file' => UploadedFile::fake()->createWithContent('specificaties.xlsx', $bytes)])->assertOk();
        $upload($download)->assertJsonPath('change_count', 0)->assertJsonPath('error_count', 0);

        $file = static fn (string|float|int $cell): string => (new XlsxWriter)->build([['name' => 'Specificaties', 'header' => ['Artikelcode', 'Min - max debiet (liter per uur)'], 'rows' => [['POMP-2', $cell]]]]);
        $upload($file('5-10'))->assertJsonPath('changes.0.new', '5 - 10 liter per uur')->assertJsonPath('error_count', 0);
        $upload($file(2.5))->assertJsonPath('changes.0.new', '2,5 liter per uur');
        // A typed 5-10 that Excel made a date of is the day number 46300 or so: never silently a flow.
        foreach ([[46300, 'd\\-mmm'], [219268, 'mmm\\-yy'], [18384, '[$-413]mmm yy']] as [$day, $format]) {
            $upload(ExcelSaved::withFormat($file($day), $format))->assertJsonPath('change_count', 0)->assertJsonPath('error_count', 1);
        }
        // The same number without a date format is just a number.
        foreach ([7000, 46300] as $number) {
            $upload($file($number))->assertJsonPath('change_count', 1)->assertJsonPath('error_count', 0);
            $upload(ExcelSaved::withFormat($file($number), '#,##0 "m3/day"'))->assertJsonPath('change_count', 1)->assertJsonPath('error_count', 0);
        }
        $upload($file('46300'))->assertJsonPath('change_count', 1);
    }

    /**
     * A minimum and a maximum on an article group, variants, loose articles and a category default.
     *
     * @return array{low: SpecAttribute, high: SpecAttribute, category: Category, articles: array<string, Article>}
     */
    private function minAndMax(): array
    {
        $category = $this->category('Bronpompen', 'Losse bronpompen');
        $low = $this->attribute('Min debiet', SpecAttribute::NUMBER, 'l/u');
        $high = $this->attribute('Max debiet', SpecAttribute::NUMBER, 'l/u');
        $high->update(['customer_help' => 'Hoeveel water de pomp geeft.', 'search_hints' => 'Qmax']);
        $low->update(['search_hints' => 'Qmin']);
        $this->link($category, [
            ['spec_attribute_id' => $low->id, 'position' => 3, 'filter' => false],
            ['spec_attribute_id' => $high->id, 'position' => 1, 'filter' => true, 'required' => true, 'default' => '9000'],
        ]);
        $group = $this->article('GRP', $category, ['is_group' => true, 'sale_price_cents' => null]);
        $articles = [
            'GRP' => $group,
            'GRP-1' => $this->article('GRP-1', $category, ['group_id' => $group->id, 'sub_values' => ['Maat' => '1']]),
            'GRP-2' => $this->article('GRP-2', $category, ['group_id' => $group->id, 'sub_values' => ['Maat' => '2']]),
            'LOS' => $this->article('LOS', $category),
            // Without a category there is no default: only the minimum is known.
            'KAAL' => $this->article('KAAL', null),
        ];
        foreach ([['GRP', $low, '1800'], ['GRP-1', $high, '5400'], ['LOS', $low, '1.125'], ['LOS', $high, '2.5'], ['KAAL', $low, '700']] as [$code, $attribute, $number]) {
            ArticleSpecValue::query()->create(['article_id' => $articles[$code]->id, 'spec_attribute_id' => $attribute->id, 'values' => [$number]]);
        }

        return ['low' => $low, 'high' => $high, 'category' => $category, 'articles' => $articles];
    }

    public function test_a_minimum_and_a_maximum_become_one_range_after_a_preview(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        ['low' => $low, 'high' => $high, 'category' => $category, 'articles' => $articles] = $this->minAndMax();
        $body = ['low' => $low->id, 'high' => $high->id, 'name' => 'Min - max debiet'];

        $preview = $this->postJson('/api/articles/spec-attributes/merge-range', $body)->assertOk()
            ->assertJsonPath('merged', false)->assertJsonPath('complete', 3)->assertJsonPath('incomplete', 2)->assertJsonPath('wrong', 0);
        $rows = [];
        foreach ((array) $preview->json('rows') as $row) {
            $this->assertIsArray($row);
            /** @var array{code: string, name: string, low: string, high: string, result: string, problem: string} $row */
            $rows[$row['code'] ?: $row['name']] = [$row['low'], $row['high'], $row['result'], $row['problem']];
        }
        $this->assertEquals([
            $category->name => ['', '9.000', '9.000 l/u', 'incomplete'],
            'GRP' => ['1.800', '9.000', '1.800 - 9.000 l/u', ''],
            'GRP-1' => ['1.800', '5.400', '1.800 - 5.400 l/u', ''],
            'LOS' => ['1,125', '2,5', '1,125 - 2,5 l/u', ''],
            'KAAL' => ['700', '', '700 l/u', 'incomplete'],
        ], $rows);
        $this->assertSame('incomplete', $preview->json('rows.0.problem'), 'What needs a look goes first.');
        $this->assertSame([2, 5], [SpecAttribute::query()->count(), ArticleSpecValue::query()->count()], 'A preview changes nothing.');

        $this->postJson('/api/articles/spec-attributes/merge-range', [...$body, 'fingerprint' => $preview->json('fingerprint')])->assertOk()->assertJsonPath('merged', true);
        $range = SpecAttribute::query()->sole();
        $this->assertSame(['Min - max debiet', SpecAttribute::RANGE, 'l/u', 'Hoeveel water de pomp geeft.'], [$range->name, $range->type, $range->unit, $range->customer_help]);
        $this->assertSame("Qmin\nQmax", $range->search_hints);
        $link = CategorySpecAttribute::query()->sole();
        $this->assertSame([$category->id, 1, true, true, ['9000']], [$link->category_id, $link->position, $link->required, $link->filter, $link->default_values]);
        $values = ArticleSpecValue::query()->get()->mapWithKeys(static fn (ArticleSpecValue $value): array => [$value->article_id => $value->values])->all();
        $this->assertEquals([
            $articles['GRP']->id => ['1800', '9000'], $articles['GRP-1']->id => ['1800', '5400'],
            $articles['LOS']->id => ['1.125', '2.5'], $articles['KAAL']->id => ['700'],
        ], $values);
        $this->assertDatabaseHas('audit_log', ['event' => 'articles.spec_attributes_merged']);
    }

    public function test_a_subcategory_keeps_the_settings_of_its_parent_in_the_range(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $parent = $this->category('Pompen', 'Alle pompen');
        $child = $this->category('Bronpompen', 'Losse bronpompen');
        $child->forceFill(['parent_id' => $parent->id])->save();
        $low = $this->attribute('Min debiet', SpecAttribute::NUMBER, 'l/u');
        $high = $this->attribute('Max debiet', SpecAttribute::NUMBER, 'l/u');
        $this->link($parent, [['spec_attribute_id' => $low->id, 'position' => 1, 'filter' => true, 'required' => true]]);
        $this->link($child, [['spec_attribute_id' => $high->id, 'position' => 4, 'filter' => false, 'required' => false]]);
        $body = ['low' => $low->id, 'high' => $high->id, 'name' => 'Min - max debiet'];

        $fingerprint = $this->postJson('/api/articles/spec-attributes/merge-range', $body)->assertOk()->json('fingerprint');
        $this->postJson('/api/articles/spec-attributes/merge-range', [...$body, 'fingerprint' => $fingerprint])->assertOk()->assertJsonPath('merged', true);

        $link = CategorySpecAttribute::query()->where('category_id', $child->id)->sole();
        $this->assertSame([1, true, true], [$link->position, $link->required, $link->filter]);
    }

    public function test_a_join_stops_when_the_preview_is_old_or_a_minimum_is_above_its_maximum(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        ['low' => $low, 'high' => $high, 'articles' => $articles] = $this->minAndMax();
        $body = ['low' => $low->id, 'high' => $high->id, 'name' => 'Min debiet'];
        $fingerprint = $this->postJson('/api/articles/spec-attributes/merge-range', $body)->assertOk()->json('fingerprint');

        ArticleSpecValue::query()->where('article_id', $articles['LOS']->id)->where('spec_attribute_id', $high->id)->update(['values' => json_encode(['1'])]);
        $this->postJson('/api/articles/spec-attributes/merge-range', [...$body, 'fingerprint' => $fingerprint])->assertConflict()->assertJsonPath('code', 'changed');
        $wrong = $this->postJson('/api/articles/spec-attributes/merge-range', $body)->assertOk()->assertJsonPath('wrong', 1)->assertJsonPath('rows.0.code', 'LOS')->assertJsonPath('rows.0.result', '');
        $this->postJson('/api/articles/spec-attributes/merge-range', [...$body, 'fingerprint' => $wrong->json('fingerprint')])->assertConflict();
        $this->assertSame([2, 5], [SpecAttribute::query()->count(), ArticleSpecValue::query()->count()]);

        // The name of one of the two may be used again.
        ArticleSpecValue::query()->where('article_id', $articles['LOS']->id)->where('spec_attribute_id', $high->id)->update(['values' => json_encode(['3'])]);
        $fresh = $this->postJson('/api/articles/spec-attributes/merge-range', $body)->assertOk()->json('fingerprint');
        $this->postJson('/api/articles/spec-attributes/merge-range', [...$body, 'fingerprint' => $fresh])->assertOk();
        $this->assertSame('Min debiet', SpecAttribute::query()->sole()->name);
    }

    public function test_only_two_numbers_of_the_own_organisation_with_the_same_unit_can_be_joined_by_an_admin(): void
    {
        $url = '/api/articles/spec-attributes/merge-range';
        $low = $this->attribute('Min debiet', SpecAttribute::NUMBER, 'l/u');
        $high = $this->attribute('Max debiet', SpecAttribute::NUMBER, 'l/u');
        $body = ['low' => $low->id, 'high' => $high->id, 'name' => 'Min - max debiet'];
        $this->postJson($url, $body)->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('artikelen.bewerken')->create());
        $this->postJson($url, $body)->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        $foreign = $this->foreign(new SpecAttribute, $other->id, ['name' => 'Max debiet', 'type' => SpecAttribute::NUMBER, 'unit' => 'l/u', 'choices' => [], 'multiple' => false]);
        $height = $this->attribute('Max opvoerhoogte', SpecAttribute::NUMBER, 'm');
        $text = $this->attribute('Materiaal', SpecAttribute::TEXT);
        $this->attribute('Bezet', SpecAttribute::TEXT, 'l/u');
        foreach ([['high', $foreign->id], ['high', $height->id], ['high', $text->id], ['high', $low->id], ['high', 'x'], ['name', 'Bezet'], ['name', '']] as [$field, $value]) {
            $this->postJson($url, [...$body, $field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->postJson($url, [...$body, 'fingerprint' => str_repeat('a', 64)])->assertConflict();
        $this->assertSame(5, SpecAttribute::query()->count());
    }

    /**
     * Saves a model in another organisation.
     *
     * @template T of Model
     *
     * @param  T  $model
     * @param  array<string, mixed>  $values
     * @return T
     */
    private function foreign(Model $model, string $tenantId, array $values): Model
    {
        $model->forceFill(['tenant_id' => $tenantId, ...$values])->save();

        return $model;
    }
}
