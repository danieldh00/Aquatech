<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Labels\LabelTemplates;
use App\Domains\Audit\AuditEntry;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Label templates (Beheer) and the label PDF for chosen articles (ADR 0111).
 */
final class LabelsTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function template(array $extra = []): array
    {
        return ['name' => 'Klein', 'width_mm' => 57, 'height_mm' => 32, 'barcode' => 'auto', 'show_name' => true, 'show_code' => true, 'show_price' => true, 'price' => 'incl', ...$extra];
    }

    public function test_rights_on_every_route(): void
    {
        $this->getJson('/api/articles/label-templates')->assertUnauthorized();
        $this->putJson('/api/articles/label-templates', [])->assertUnauthorized();
        $this->postJson('/api/articles/labels', [])->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/articles/label-templates')->assertForbidden();
        $this->postJson('/api/articles/labels', [])->assertForbidden();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/articles/label-templates')->assertOk();
        $this->putJson('/api/articles/label-templates', ['templates' => [$this->template()]])->assertForbidden();
    }

    public function test_without_templates_the_two_zebra_rolls_apply(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->getJson('/api/articles/label-templates')->assertOk()
            ->assertJsonPath('default_key', 'zebra-57x32')
            ->assertJsonPath('templates.1.key', 'zebra-102x51')
            ->assertJsonPath('templates.1.width_mm', 102);
    }

    public function test_the_templates_are_saved_and_checked(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson('/api/articles/label-templates', [])->assertUnprocessable()->assertJsonValidationErrors('templates');
        $this->putJson('/api/articles/label-templates', ['templates' => [$this->template(['width_mm' => 10])]])->assertUnprocessable()
            ->assertJsonValidationErrors(['templates.0.width_mm' => 'Een etiket is minstens 15 mm breed.']);
        $this->putJson('/api/articles/label-templates', ['templates' => [$this->template(['barcode' => 'qr'])]])->assertUnprocessable();
        $this->putJson('/api/articles/label-templates', ['templates' => [$this->template(), $this->template(['name' => 'KLEIN'])]])->assertUnprocessable()->assertJsonValidationErrors('templates');

        $this->putJson('/api/articles/label-templates', ['templates' => [$this->template(), $this->template(['name' => 'Groot', 'width_mm' => 102.3, 'height_mm' => 51])], 'default_key' => 'groot'])
            ->assertOk()->assertJsonPath('default_key', 'groot')->assertJsonPath('templates.1.width_mm', 102.5);
        $this->getJson('/api/articles/label-templates')->assertOk()->assertJsonPath('templates.0.key', 'klein');
        $this->assertTrue(AuditEntry::query()->where('event', 'articles.label_templates_updated')->exists());
    }

    public function test_a_new_template_can_be_the_default_by_its_position(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson('/api/articles/label-templates', ['templates' => [$this->template(), $this->template(['name' => 'Nieuw'])], 'default_key' => null, 'default_index' => 1])
            ->assertOk()->assertJsonPath('default_key', 'nieuw');
        $this->putJson('/api/articles/label-templates', ['templates' => [$this->template()], 'default_index' => 99])->assertUnprocessable();
        // A form sends the position as text; null means no new default.
        $this->putJson('/api/articles/label-templates', ['templates' => [$this->template(), $this->template(['name' => 'Tekst'])], 'default_key' => null, 'default_index' => '1'])
            ->assertOk()->assertJsonPath('default_key', 'tekst');
        $this->putJson('/api/articles/label-templates', ['templates' => [$this->template()], 'default_key' => null, 'default_index' => null])->assertOk();
    }

    public function test_an_article_of_another_tenant_is_not_found(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        $foreign = (new Article)->forceFill(['tenant_id' => $other->id, 'code' => 'ANDERS.1', 'name' => 'Artikel van een ander', 'unit' => 'st', 'vat_rate' => 21]);
        $foreign->save();
        $own = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'KBI.20'])));

        $this->postJson('/api/articles/labels', ['items' => [['id' => $foreign->id, 'qty' => 1]]])->assertNotFound();
        $this->postJson('/api/articles/labels', ['items' => [['id' => strtoupper($own), 'qty' => 1]]])->assertOk();
    }

    public function test_a_pdf_has_one_page_per_label_on_the_label_size(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $withEan = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'KBI.20', 'name' => 'Koppeling binnendraad 20', 'ean' => '4006381333931'])));
        $withoutEan = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'KBI.25', 'name' => 'Koppeling binnendraad 25'])));

        $response = $this->postJson('/api/articles/labels', ['items' => [['id' => $withEan, 'qty' => 2], ['id' => $withoutEan, 'qty' => 1]]]);

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $pdf = $response->getContent();
        $this->assertIsString($pdf);
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertSame(3, preg_match_all('/\/Type \/Page \//', $pdf));
        // 57 x 32 mm in points.
        $this->assertStringContainsString('/MediaBox [0 0 161.57 90.71]', $pdf);
        $this->assertTrue(AuditEntry::query()->where('event', 'articles.labels_printed')->where('context->labels', 3)->exists());
    }

    public function test_what_cannot_be_printed_is_reported_and_nothing_is_made(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        (new Settings)->set(LabelTemplates::KEY, ['templates' => [$this->template(['key' => 'ean', 'barcode' => 'ean']), $this->template(['name' => 'Laag', 'height_mm' => 15])]]);
        $plain = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'KBI.25'])));

        $this->postJson('/api/articles/labels', ['template' => 'ean', 'items' => [['id' => $plain, 'qty' => 1]]])->assertUnprocessable()
            ->assertJsonPath('errors.items.0', 'Niet af te drukken: KBI.25: geen geldige EAN.');
        $this->postJson('/api/articles/labels', ['template' => 'laag', 'items' => [['id' => $plain, 'qty' => 1]]])->assertUnprocessable()
            ->assertJsonValidationErrors('items');
        $this->postJson('/api/articles/labels', ['template' => 'bestaat-niet', 'items' => [['id' => $plain, 'qty' => 1]]])->assertUnprocessable()->assertJsonValidationErrors('template');
    }

    public function test_the_input_is_checked(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $group = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'GRP', 'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['20', '25']]]])));
        $plain = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'KBI.25'])));

        $this->postJson('/api/articles/labels', [])->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->postJson('/api/articles/labels', ['items' => [['id' => $plain, 'qty' => 0]]])->assertUnprocessable();
        $this->postJson('/api/articles/labels', ['items' => [['id' => $plain, 'qty' => 400], ['id' => $group, 'qty' => 200]]])->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->postJson('/api/articles/labels', ['items' => [['id' => $group, 'qty' => 1]]])->assertUnprocessable()
            ->assertJsonPath('errors.items.0', 'GRP heeft subartikelen: druk de etiketten per subartikel af.');
        $this->postJson('/api/articles/labels', ['items' => [['id' => '0193a1c2-0000-7000-8000-00000000ffff', 'qty' => 1]]])->assertNotFound();
    }

    public function test_the_old_templates_are_cleaned_like_new_ones(): void
    {
        $config = LabelTemplates::clean([
            'templates' => [['key' => 'zebra-57x32', 'name' => 'Zebra', 'widthMm' => 57, 'heightMm' => 200, 'barcode' => 'ean', 'showName' => false, 'price' => 'excl'], ['name' => 'Zebra']],
            'defaultKey' => 'bestaat-niet',
        ]);

        $this->assertSame('zebra-57x32', $config['default_key']);
        $this->assertSame(150.0, $config['templates'][0]['height_mm']);
        $this->assertFalse($config['templates'][0]['show_name']);
        $this->assertSame('excl', $config['templates'][0]['price']);
        $this->assertSame('zebra', $config['templates'][1]['key']);
    }
}
