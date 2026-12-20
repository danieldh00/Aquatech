<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleDocument;
use App\Domains\Articles\Specs\ArticleSpecReader;
use App\Domains\Articles\Specs\SpecValidator;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Reading specifications from the PDFs of an article with the organisation's AI: only what the file proves is added,
 * own specifications are never overwritten, and the failures are readable.
 */
final class ArticleSpecReadingTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /** @var array<mixed> */
    public array $answer = [];

    public ?OrderDocumentFailed $failure = null;

    protected function setUp(): void
    {
        parent::setUp();
        $test = $this;
        $this->app->instance(ArticleSpecReader::class, new class($test) implements ArticleSpecReader
        {
            public function __construct(private readonly ArticleSpecReadingTest $test) {}

            public function read(string $apiKey, string $model, array $files): array
            {
                if ($this->test->failure !== null) {
                    throw $this->test->failure;
                }

                return ['answer' => $this->test->answer, 'model' => $model];
            }
        });
        $settings = app(Settings::class);
        $settings->set('anthropicApiKey', 'sk-ant-test-0000000000000000');
        $settings->set('aiEnabled', true);
    }

    /** @param array<string, mixed> $extra */
    private function articleWithPdf(array $extra = []): Article
    {
        $article = new Article;
        $article->forceFill(['code' => 'SPEC.1', 'name' => 'Pomp', 'unit' => 'st', 'vat_rate' => 21] + $extra)->save();
        $this->post("/api/articles/{$article->id}/documents", ['document' => UploadedFile::fake()->createWithContent('data.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n")], ['Accept' => 'application/json'])->assertCreated();

        return $article;
    }

    public function test_rights_and_unknown_article(): void
    {
        $id = (string) Str::uuid7();
        $this->postJson("/api/articles/{$id}/documents/specs")->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson("/api/articles/{$id}/documents/specs")->assertForbidden();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->postJson("/api/articles/{$id}/documents/specs")->assertNotFound();
    }

    public function test_only_proven_new_specifications_are_added(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->articleWithPdf(['specifications' => [['name' => 'Materiaal', 'value' => 'Messing']]]);
        $this->answer = ['specifications' => [
            ['name' => 'Werkdruk', 'value' => '6 bar', 'source' => 'data.pdf', 'quote' => 'Maximale werkdruk: 6 bar bij 20 graden'],
            ['name' => 'Materiaal', 'value' => 'Kunststof', 'source' => 'data.pdf', 'quote' => 'Materiaal kunststof'],
            ['name' => 'Debiet', 'value' => '12 m3/h', 'source' => 'data.pdf', 'quote' => 'Debiet 10 m3/h'],
            ['name' => 'Gewicht', 'value' => '2 kg', 'source' => 'ander.pdf', 'quote' => 'Gewicht 2 kg'],
            ['name' => 'Kleur', 'value' => 'Blauw', 'source' => 'data.pdf', 'quote' => ''],
            ['name' => 'Kwaliteit', 'value' => 'RVS', 'source' => 'data.pdf', 'quote' => 'Kwaliteit'],
        ]];

        $this->postJson("/api/articles/{$article->id}/documents/specs")->assertOk()
            ->assertJsonPath('added', [['name' => 'Werkdruk', 'value' => '6 bar', 'source' => 'data.pdf', 'quote' => 'Maximale werkdruk: 6 bar bij 20 graden']])
            ->assertJsonPath('skipped', 5);

        // S-04: a found specification is a draft with its source; the own list stays as it was (the shop reads only that).
        $saved = Article::query()->findOrFail($article->id);
        $this->assertSame([['name' => 'Materiaal', 'value' => 'Messing']], $saved->specifications);
        $this->assertEquals([['name' => 'Werkdruk', 'value' => '6 bar', 'source' => 'data.pdf', 'quote' => 'Maximale werkdruk: 6 bar bij 20 graden']], $saved->specifications_draft);
        $this->assertDatabaseHas('ai_usage', ['feature' => 'kenmerken_pdf']);
    }

    public function test_refused_without_pdf_for_a_sub_article_and_when_ai_is_off(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $bare = new Article;
        $bare->forceFill(['code' => 'BARE.1', 'name' => 'Kaal', 'unit' => 'st', 'vat_rate' => 21])->save();
        $this->postJson("/api/articles/{$bare->id}/documents/specs")->assertUnprocessable()->assertJsonPath('code', 'no_documents');

        $group = $this->articleWithPdf();
        $sub = new Article;
        $sub->forceFill(['code' => 'SUB.1', 'name' => 'Sub', 'unit' => 'st', 'vat_rate' => 21, 'group_id' => $group->id])->save();
        $this->postJson("/api/articles/{$sub->id}/documents/specs")->assertUnprocessable()->assertJsonPath('code', 'sub_article');

        app(Settings::class)->set('aiEnabled', false);
        $this->postJson("/api/articles/{$group->id}/documents/specs")->assertStatus(409)->assertJsonPath('code', 'disabled');
        app(Settings::class)->set('aiEnabled', true);
        app(Settings::class)->set('anthropicApiKey', '');
        $this->postJson("/api/articles/{$group->id}/documents/specs")->assertStatus(409)->assertJsonPath('code', 'not_configured');
    }

    public function test_a_failing_service_gives_a_readable_error_and_nothing_is_written(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->articleWithPdf();
        $this->failure = new OrderDocumentFailed('auth', 'De API-sleutel wordt geweigerd.');
        $this->postJson("/api/articles/{$article->id}/documents/specs")->assertStatus(502)->assertJsonPath('code', 'auth');
        $this->assertSame([], Article::query()->findOrFail($article->id)->specifications);
    }

    public function test_pdfs_that_are_together_too_large_are_not_sent_and_cost_no_quota(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->articleWithPdf();
        ArticleDocument::query()->where('article_id', $article->id)->update(['size_bytes' => 25_000_000]);

        $this->postJson("/api/articles/{$article->id}/documents/specs")->assertUnprocessable()->assertJsonPath('code', 'too_large');
        $this->assertDatabaseMissing('ai_usage', ['feature' => 'kenmerken_pdf']);
    }

    public function test_an_article_of_another_tenant_is_not_found(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        $foreign = (new Article)->forceFill(['tenant_id' => $other->id, 'code' => 'ANDERS.1', 'name' => 'Van een ander', 'unit' => 'st', 'vat_rate' => 21]);
        $foreign->save();

        $this->postJson("/api/articles/{$foreign->id}/documents/specs")->assertNotFound();
    }

    public function test_validator_limits_and_number_matching(): void
    {
        $answer = ['specifications' => [
            ['name' => 'A', 'value' => '1,5 bar', 'source' => 'f.pdf', 'quote' => 'druk 1,5 bar'],
            ['name' => 'B', 'value' => '15 bar', 'source' => 'f.pdf', 'quote' => 'druk 1,5 bar'],
            ['name' => 'C', 'value' => 'goed', 'source' => 'f.pdf', 'quote' => 'goed'],
            ['name' => 'D', 'value' => '2 kg', 'source' => 'f.pdf', 'quote' => 'gewicht 2,5 kg'],
            ['name' => 'E', 'value' => '6 bar', 'source' => 'f.pdf', 'quote' => 'maximale 6 m3/h'],
            ['name' => 'F', 'value' => '25mm', 'source' => 'f.pdf', 'quote' => 'diameter 25 cm'],
            ['name' => 'G', 'value' => '6bar', 'source' => 'f.pdf', 'quote' => 'werkdruk 6 m'],
            ['name' => 'H', 'value' => '1 m', 'source' => 'f.pdf', 'quote' => 'lengte 1 mm'],
            'rommel',
        ]];
        $result = SpecValidator::validate($answer, ['f.pdf'], []);
        $this->assertSame([['name' => 'A', 'value' => '1,5 bar', 'source' => 'f.pdf', 'quote' => 'druk 1,5 bar'], ['name' => 'C', 'value' => 'goed', 'source' => 'f.pdf', 'quote' => 'goed']], $result['added']);
        $this->assertSame(7, $result['skipped']);
        $this->assertSame([], SpecValidator::validate([], ['f.pdf'], [])['added']);
    }
}
