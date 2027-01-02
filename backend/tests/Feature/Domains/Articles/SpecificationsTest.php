<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Brand;
use App\Domains\Articles\Category;
use App\Domains\Articles\Specifications\ArticleSpecValue;
use App\Domains\Articles\Specifications\CategorySpecAttribute;
use App\Domains\Articles\Specifications\SpecAttribute;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Spreadsheet\XlsxWriter;
use App\Support\Spreadsheet\ZipReader;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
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
        $file = UploadedFile::fake()->createWithContent('specificaties.xlsx', (new XlsxWriter)->build([['name' => 'Specificaties', 'header' => ['Artikelcode', 'Naam', 'Leverancierscode', 'Spanning'], 'rows' => [['VREEMD-1', 'Vreemd', '', '230 V']]]]));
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
        $this->assertSame(['Artikelcode', 'Naam', 'Leverancierscode', 'Spanning', 'Vermogen (kW)'], $table['headers']);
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

    /** The type "bereik" is gone; what was filled in stays as text (Melding: TAK-0640). */
    public function test_a_range_of_before_becomes_a_text_without_losing_a_number(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $migration = require database_path('migrations/0704_turn_range_spec_attributes_into_text.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'down') && method_exists($migration, 'up'));
        $migration->down();
        $category = $this->category('Bronpompen', 'Losse bronpompen');
        $flow = $this->attribute('Min - max debiet', 'bereik', 'liter per uur');
        $other = $this->attribute('Max debiet', SpecAttribute::NUMBER, 'liter per uur');
        $this->link($category, [['spec_attribute_id' => $flow->id, 'position' => 0]]);
        CategorySpecAttribute::query()->update(['default_values' => json_encode(['-10', '40.5'])]);
        $stored = [];
        foreach (['A' => ['1800', '5400'], 'B' => ['10800'], 'C' => ['0.5', '2.25']] as $code => $values) {
            $stored[$code] = ArticleSpecValue::query()->create(['article_id' => $this->article($code, $category)->id, 'spec_attribute_id' => $flow->id, 'values' => $values])->id;
        }
        $number = ArticleSpecValue::query()->create(['article_id' => Article::query()->where('code', 'A')->sole()->id, 'spec_attribute_id' => $other->id, 'values' => ['5400']]);

        $migration->up();

        $this->assertSame(SpecAttribute::TEXT, $flow->refresh()->type);
        $this->assertSame([['1.800 - 5.400 liter per uur'], ['10.800 liter per uur'], ['0,5 - 2,25 liter per uur']], array_map(static fn (string $id): array => ArticleSpecValue::query()->findOrFail($id)->values, array_values($stored)));
        $this->assertSame(['-10 tot 40,5 liter per uur'], CategorySpecAttribute::query()->sole()->default_values);
        $this->assertSame([SpecAttribute::NUMBER, ['5400']], [$other->refresh()->type, $number->refresh()->values]);
        $this->postJson('/api/articles/spec-attributes', ['name' => 'Nog een', 'type' => 'bereik', 'unit' => ''])->assertJsonValidationErrors('type');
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
