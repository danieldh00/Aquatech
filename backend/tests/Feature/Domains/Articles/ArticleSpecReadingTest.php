<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Category;
use App\Domains\Articles\Media\ArticleDocument;
use App\Domains\Articles\Media\ArticleImage;
use App\Domains\Articles\Specifications\ArticleSpecValue;
use App\Domains\Articles\Specifications\CategorySpecAttribute;
use App\Domains\Articles\Specifications\SpecAttribute;
use App\Domains\Articles\Specs\AnthropicArticleSpecReader;
use App\Domains\Articles\Specs\AnthropicArticleSpecSearcher;
use App\Domains\Articles\Specs\ArticleSpecReader;
use App\Domains\Articles\Specs\ArticleSpecSearcher;
use App\Domains\Articles\Specs\SpecTranslator;
use App\Domains\Articles\Specs\SpecUnit;
use App\Domains\Articles\Specs\SpecValidator;
use App\Domains\Articles\Specs\SpecWording;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use LogicException;
use Tests\TestCase;

/**
 * Reading values for the block "Specificaties" from the PDFs and photos of an article with the organisation's AI
 * (Melding: TAK-0631): only the attributes of the category, in the unit and choices of the field, per variant, and
 * nothing is stored.
 */
final class ArticleSpecReadingTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /** @var list<array<string, mixed>> */
    public array $answer = [];

    public ?OrderDocumentFailed $failure = null;

    /** @var array{files: list<array<string, string>>, attributes: list<array<string, mixed>>, articles: list<array<string, string>>}|null */
    public ?array $asked = null;

    /** @var list<string> pages of the internet search */
    public array $pages = ['https://www.voorbeeld.nl/pomp'];

    private Category $pumps;

    /** @var array<string, SpecAttribute> */
    private array $attributes = [];

    protected function setUp(): void
    {
        parent::setUp();
        $test = $this;
        $this->app->instance(ArticleSpecReader::class, new class($test) implements ArticleSpecReader
        {
            public function __construct(private readonly ArticleSpecReadingTest $test) {}

            public function read(string $apiKey, string $model, array $files, array $attributes, array $articles): array
            {
                $this->test->asked = ['files' => $files, 'attributes' => $attributes, 'articles' => $articles];
                if ($this->test->failure !== null) {
                    throw $this->test->failure;
                }

                return ['answer' => ['values' => $this->test->answer], 'model' => $model];
            }
        });
        $this->app->instance(ArticleSpecSearcher::class, new class($test) implements ArticleSpecSearcher
        {
            public function __construct(private readonly ArticleSpecReadingTest $test) {}

            public function search(string $apiKey, string $model, array $attributes, array $articles): array
            {
                $this->test->asked = ['files' => [], 'attributes' => $attributes, 'articles' => $articles];
                if ($this->test->failure !== null) {
                    throw $this->test->failure;
                }

                return ['answer' => ['values' => $this->test->answer], 'urls' => $this->test->pages, 'model' => $model];
            }
        });
        $settings = app(Settings::class);
        $settings->set('anthropicApiKey', 'sk-ant-test-0000000000000000');
        $settings->set('aiEnabled', true);

        // The attributes hang on the parent: the article gets them through inheritance.
        $main = $this->category('Bronpompen');
        $this->pumps = new Category;
        $this->pumps->forceFill(['name' => 'Complete bronpompen', 'level' => 2, 'parent_id' => $main->id])->save();
        foreach ([
            'k1' => ['Maximale capaciteit', SpecAttribute::NUMBER, 'liter per uur', []],
            'k2' => ['Persaansluiting', SpecAttribute::CHOICE, '', ['1"', '5/4"']],
            'k3' => ['Lengte stroomkabel (meter)', SpecAttribute::NUMBER, '', []],
            'k4' => ['Droogloopbeveiliging', SpecAttribute::YES_NO, '', []],
            'k5' => ['Materiaal', SpecAttribute::TEXT, '', []],
        ] as $key => [$name, $type, $unit, $choices]) {
            $this->attributes[$key] = SpecAttribute::query()->create(['name' => $name, 'type' => $type, 'unit' => $unit, 'choices' => $choices, 'multiple' => false]);
            CategorySpecAttribute::query()->create(['category_id' => $main->id, 'spec_attribute_id' => $this->attributes[$key]->id, 'position' => (int) $key[1], 'filter_position' => 0, 'filter_mode' => 'range']);
        }
    }

    /** @param array<string, mixed> $extra */
    private function article(string $code, array $extra = []): Article
    {
        $article = new Article;
        $article->forceFill(['code' => $code, 'name' => 'Pomp '.$code, 'unit' => 'st', 'vat_rate' => 21, 'category_id' => $this->pumps->id] + $extra)->save();

        return $article;
    }

    private function addPdf(Article $article, string $name = 'data.pdf'): void
    {
        $content = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Name ({$name}) >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        $this->post("/api/articles/{$article->id}/documents", ['document' => UploadedFile::fake()->createWithContent($name, $content)], ['Accept' => 'application/json'])->assertCreated();
    }

    private function addPhoto(Article $article, string $name = 'typeplaatje.png'): void
    {
        $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
        $this->post("/api/articles/{$article->id}/image", ['image' => UploadedFile::fake()->createWithContent($name, $png)], ['Accept' => 'application/json'])->assertSuccessful();
    }

    /**
     * @param  list<Article>  $articles
     * @return array{articles: list<string>, attributes: list<string>}
     */
    private function question(array $articles): array
    {
        return ['articles' => array_map(static fn (Article $article): string => $article->id, $articles), 'attributes' => array_values(array_map(static fn (SpecAttribute $attribute): string => $attribute->id, $this->attributes))];
    }

    /**
     * One value of the AI.
     *
     * @param  array<string, string>  $extra
     * @return array<string, string>
     */
    private static function value(string $attribute, string $text, string $value, array $extra = []): array
    {
        return ['attribute' => $attribute, 'article' => 'a1', 'source' => 'b1', 'text' => $text, 'amount' => '', 'unit' => '', 'value' => $value, 'row' => '', 'quote' => 'Regel: '.$text, 'certainty' => 'zeker', 'reason' => '', ...$extra];
    }

    /**
     * The proposals of a read by "article code.attribute key".
     *
     * @param  list<Article>  $articles
     * @return array<string, array<string, mixed>>
     */
    private function read(Article $article, array $articles, string $path = 'documents/specs'): array
    {
        $codes = array_column(array_map(static fn (Article $row): array => ['id' => $row->id, 'code' => $row->code], $articles), 'code', 'id');
        $keys = array_flip(array_map(static fn (SpecAttribute $attribute): string => $attribute->id, $this->attributes));
        $result = [];
        foreach ((array) $this->postJson("/api/articles/{$article->id}/{$path}", $this->question($articles))->assertOk()->json('proposals') as $proposal) {
            $this->assertIsArray($proposal);
            /** @var array{article: string, attribute: string}&array<string, mixed> $proposal */
            $result[$codes[$proposal['article']].'.'.$keys[$proposal['attribute']]] = $proposal;
        }

        return $result;
    }

    public function test_rights_and_unknown_article(): void
    {
        $id = (string) Str::uuid7();
        $this->postJson("/api/articles/{$id}/documents/specs")->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->postJson("/api/articles/{$id}/documents/specs")->assertForbidden();
        $this->actingAs(User::factory()->staff()->create());
        $this->postJson("/api/articles/{$id}/documents/specs")->assertNotFound();
        $this->postJson("/api/articles/{$this->article('P.1')->id}/documents/specs")->assertUnprocessable()->assertJsonValidationErrors(['articles', 'attributes']);
    }

    public function test_values_come_in_the_unit_and_choices_of_the_field_and_nothing_is_stored(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('P.1', ['description' => 'Eigen tekst', 'specifications' => [['name' => 'Kleur', 'value' => 'rood']]]);
        $this->addPdf($article);
        $this->answer = [
            self::value('k1', '5,4 m³/h', '5400', ['amount' => '5.4', 'unit' => 'm³/h', 'quote' => 'Q max m³/h 1,8 - 5,4 m³/h', 'row' => 'S4 4/9']),
            self::value('k2', '1 1/4"', '5/4"'),
            self::value('k3', '15 m', '15', ['amount' => '15', 'unit' => 'm']),
            self::value('k4', 'dry run protection', 'ja', ['certainty' => 'twijfel', 'reason' => 'Alleen bij de kit.']),
            self::value('k5', 'RVS', 'RVS'),
            // Never asked: an attribute of its own.
            self::value('k9', '80 mm', '80'),
        ];

        $found = $this->read($article, [$article]);

        $this->assertSame(['P.1.k1', 'P.1.k2', 'P.1.k3', 'P.1.k4', 'P.1.k5'], array_keys($found));
        $this->assertSame([['5400'], true, '', 'data.pdf', 'pdf', 'S4 4/9'], [$found['P.1.k1']['values'], $found['P.1.k1']['converted'], $found['P.1.k1']['doubt'], $found['P.1.k1']['source'], $found['P.1.k1']['kind'], $found['P.1.k1']['row']]);
        // Another spelling of the choice is a proposal to look at.
        $this->assertSame([['5/4"'], 'Controleer de keuze: in de bron staat "1 1/4"".'], [$found['P.1.k2']['values'], $found['P.1.k2']['doubt']]);
        $this->assertSame([['15'], false, ''], [$found['P.1.k3']['values'], $found['P.1.k3']['converted'], $found['P.1.k3']['doubt']]);
        $this->assertSame([['ja'], 'Alleen bij de kit.'], [$found['P.1.k4']['values'], $found['P.1.k4']['doubt']]);
        $this->assertSame(['RVS'], $found['P.1.k5']['values']);

        $saved = $article->fresh();
        $this->assertSame(['Eigen tekst', [['name' => 'Kleur', 'value' => 'rood']], []], [$saved?->description, $saved?->specifications, $saved?->specifications_draft]);
        $this->assertSame(0, ArticleSpecValue::query()->count());
        $this->assertDatabaseHas('ai_usage', ['feature' => 'kenmerken_pdf']);
        // Synonyms need the names; the codes tell which row of a series is this article.
        $this->assertSame(['Maximale capaciteit', 'Persaansluiting', 'Lengte stroomkabel (meter)', 'Droogloopbeveiliging', 'Materiaal'], array_column($this->asked['attributes'] ?? [], 'name'));
        $this->assertStringContainsString('"artikelcode":"P.1"', $this->asked['articles'][0]['text'] ?? '');
    }

    public function test_what_is_not_proven_or_not_in_the_list_is_never_filled_in(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('P.1');
        $this->addPdf($article);
        $this->answer = [
            // The number does not stand in the quoted line.
            self::value('k1', '6,1 m3/h', '6100', ['amount' => '6.1', 'unit' => 'm3/h', 'quote' => 'Qmax 5,4 m3/h']),
            self::value('k2', '2"', '2"'),
            // Not clear which column is this pump.
            self::value('k3', '', '', ['certainty' => 'rij_onbekend', 'quote' => '']),
            self::value('k5', 'RVS', 'RVS', ['source' => 'b7']),
        ];

        $found = $this->read($article, [$article]);

        $this->assertSame(['P.1.k2' => 'no_choice', 'P.1.k3' => 'row_unknown'], array_map(static fn (array $row): mixed => $row['status'], $found));
        $this->assertSame([[], '2"'], [$found['P.1.k2']['values'], $found['P.1.k2']['text']]);
        $this->assertSame(['1"', '5/4"'], $this->attributes['k2']->fresh()?->choices);
    }

    public function test_a_wrong_calculation_or_unknown_unit_is_a_doubt(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('P.1');
        $this->addPdf($article);
        $this->answer = [
            self::value('k1', '90 l/min', '9000', ['amount' => '90', 'unit' => 'l/min']),
            self::value('k3', '15 voet', '4.57', ['amount' => '15', 'unit' => 'voet']),
        ];

        $found = $this->read($article, [$article]);

        $this->assertSame([['5400'], 'Controleer de omrekening van "90 l/min".'], [$found['P.1.k1']['values'], $found['P.1.k1']['doubt']]);
        $this->assertSame([['4.57'], 'Controleer de eenheid: in de bron staat "15 voet".'], [$found['P.1.k3']['values'], $found['P.1.k3']['doubt']]);
    }

    public function test_a_number_that_is_ten_or_a_thousand_times_off_is_a_doubt(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('P.1');
        $this->addPdf($article);
        foreach ([
            // text, unit, amount of the AI, sure
            ['50 m', 'm', '5', false], ['50 m', 'm', '50', true], ['1.500 m', 'm', '1.5', false], ['1.500 m', 'm', '1500', true], ['1 500 m', 'm', '1500', true],
            ['1,5 m', 'm', '15', false], ['1.50 m', 'm', '1.5', true], ['0.125 m', 'm', '0.125', true], ['1.500,25 m', 'm', '1500.25', true], ['2 x 15 m', 'm', '15', true],
            ['1,250 m', 'm', '1250', false], ['1,250 m', 'm', '1.25', false], ['0,125 m', 'm', '0.125', true], ['1,500,000 m', 'm', '1500000', true],
        ] as [$text, $unit, $amount, $sure]) {
            $this->answer = [self::value('k3', $text, $amount, ['amount' => $amount, 'unit' => $unit])];
            $this->assertSame($sure ? '' : 'Controleer het getal: in de bron staat "'.$text.'".', $this->read($article, [$article])['P.1.k3']['doubt'], $text.' > '.$amount);
        }
    }

    public function test_words_have_to_stand_in_the_quoted_line(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('P.1');
        $this->addPdf($article);
        $this->answer = [self::value('k5', 'Messing', 'Messing', ['quote' => 'Materiaal: RVS']), self::value('k4', 'ja', 'ja', ['quote' => 'Bouwjaar onbekend'])];
        $this->assertSame([], $this->read($article, [$article]));

        $this->answer = [self::value('k5', 'RVS', 'Messing')];
        $this->assertSame('Controleer de waarde: in de bron staat "RVS".', $this->read($article, [$article])['P.1.k5']['doubt']);
        $this->answer = [self::value('k5', 'DN 150', 'DN 15')];
        $this->assertSame('Controleer de waarde: in de bron staat "DN 150".', $this->read($article, [$article])['P.1.k5']['doubt']);
        $this->answer = [self::value('k5', 'rvs', 'RVS', ['quote' => 'Materiaal: RVS/brons'])];
        $this->assertSame('', $this->read($article, [$article])['P.1.k5']['doubt']);
    }

    public function test_shared_files_keep_their_key_whatever_variants_are_asked(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->article('G', ['is_group' => true, 'options' => [['name' => 'Type', 'values' => ['4/9', '4/14']]]]);
        $first = $this->article('G.1', ['group_id' => $group->id, 'sub_values' => ['Type' => '4/9'], 'sub_sort' => 1]);
        $second = $this->article('G.2', ['group_id' => $group->id, 'sub_values' => ['Type' => '4/14'], 'sub_sort' => 2]);
        $this->addPdf($first, 'variant.pdf');
        $this->addPdf($group, 'serie.pdf');
        $this->addPhoto($group, 'serie.png');

        $this->read($group, [$first]);
        $this->assertSame(['b1' => 'serie.pdf', 'b2' => 'serie', 'b3' => 'variant.pdf'], array_column($this->asked['files'] ?? [], 'name', 'key'));
        $this->read($group, [$second]);
        $this->assertSame(['b1' => 'serie.pdf', 'b2' => 'serie'], array_column($this->asked['files'] ?? [], 'name', 'key'));
    }

    /** Melding: TAK-0634. */
    public function test_of_the_article_five_photos_are_read_and_of_a_variant_the_main_one(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->article('G', ['is_group' => true, 'options' => [['name' => 'Type', 'values' => ['4/9']]]]);
        $variant = $this->article('G.1', ['group_id' => $group->id, 'sub_values' => ['Type' => '4/9'], 'sub_sort' => 1]);
        $add = static function (Article $article, string $name, int $position, int $bytes = 1): void {
            (new ArticleImage)->forceFill(['article_id' => $article->id, 'name' => $name, 'mime' => 'image/png', 'width' => 1, 'height' => 1, 'size_bytes' => $bytes, 'content_hash' => hash('sha256', $article->code.$name), 'data' => Crypt::encryptString($name), 'position' => $position])->save();
        };
        foreach (range(1, 7) as $number) {
            // The third would go over the limit for one request.
            $add($group, "g{$number}", $number, $number === 3 ? 20_000_000 : 1);
        }
        $add($variant, 'v2', 2);
        $add($variant, 'v1', 1);

        $this->read($group, [$variant]);

        $this->assertSame(['g1', 'g2', 'g4', 'g5', 'v1'], array_column($this->asked['files'] ?? [], 'name'));
        $this->assertSame(base64_encode('g4'), $this->asked['files'][2]['base64'] ?? '');
    }

    public function test_a_photo_is_a_source_and_a_pdf_goes_first(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('P.1');
        $this->addPhoto($article);
        $this->answer = [self::value('k3', '20 m', '20', ['amount' => '20', 'unit' => 'm'])];
        $found = $this->read($article, [$article]);
        $this->assertSame([['20'], 'foto', 'typeplaatje'], [$found['P.1.k3']['values'], $found['P.1.k3']['kind'], $found['P.1.k3']['source']]);
        $this->assertSame('image/png', $this->asked['files'][0]['media_type'] ?? '');

        $this->addPdf($article);
        $this->answer = [
            self::value('k3', '20 m', '20', ['amount' => '20', 'unit' => 'm', 'source' => 'b2']),
            self::value('k3', '15 m', '15', ['amount' => '15', 'unit' => 'm']),
        ];
        $found = $this->read($article, [$article]);
        $this->assertSame([['15'], 'pdf', 'Er is ook een andere waarde gevonden: "20 m" in typeplaatje.'], [$found['P.1.k3']['values'], $found['P.1.k3']['kind'], $found['P.1.k3']['doubt']]);
    }

    public function test_an_article_group_gets_values_per_variant(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->article('G', ['is_group' => true, 'options' => [['name' => 'Type', 'values' => ['4/9', '4/14']]]]);
        $first = $this->article('G.1', ['group_id' => $group->id, 'sub_values' => ['Type' => '4/9'], 'sub_sort' => 1]);
        $second = $this->article('G.2', ['group_id' => $group->id, 'sub_values' => ['Type' => '4/14'], 'sub_sort' => 2]);
        $this->addPdf($group);
        $this->addPhoto($second, 'plaatje twee.png');
        $this->answer = [
            self::value('k3', '15 m', '15', ['amount' => '15', 'unit' => 'm', 'row' => '4/9']),
            self::value('k3', '30 m', '30', ['amount' => '30', 'unit' => 'm', 'row' => '4/14', 'article' => 'a2']),
            // The photo of the second variant says nothing about the first.
            self::value('k1', '5400 l/h', '5400', ['amount' => '5400', 'unit' => 'l/h', 'source' => 'b2']),
            self::value('k1', '7200 l/h', '7200', ['amount' => '7200', 'unit' => 'l/h', 'source' => 'b2', 'article' => 'a2']),
        ];

        $found = $this->read($group, [$first, $second]);

        $this->assertSame(['G.1.k3' => ['15'], 'G.2.k3' => ['30'], 'G.2.k1' => ['7200']], array_map(static fn (array $row): mixed => $row['values'], $found));
        $this->assertSame(['', 'a2'], array_column($this->asked['files'] ?? [], 'article'));
        $this->assertStringContainsString('"variant":"4/14"', $this->asked['articles'][1]['text'] ?? '');

        // Only what belongs to this article is asked.
        $this->postJson("/api/articles/{$group->id}/documents/specs", $this->question([$this->article('ANDER')]))->assertUnprocessable()->assertJsonPath('code', 'nothing_asked');
        $this->postJson("/api/articles/{$first->id}/documents/specs", $this->question([$first]))->assertUnprocessable()->assertJsonPath('code', 'sub_article');
    }

    public function test_refused_without_files_and_when_ai_is_off(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('P.1');
        $this->postJson("/api/articles/{$article->id}/documents/specs", $this->question([$article]))->assertUnprocessable()->assertJsonPath('code', 'no_documents');

        $this->addPdf($article);
        app(Settings::class)->set('aiEnabled', false);
        $this->postJson("/api/articles/{$article->id}/documents/specs", $this->question([$article]))->assertStatus(409)->assertJsonPath('code', 'disabled');
        app(Settings::class)->set('aiEnabled', true);
        app(Settings::class)->set('anthropicApiKey', '');
        $this->postJson("/api/articles/{$article->id}/documents/specs", $this->question([$article]))->assertStatus(409)->assertJsonPath('code', 'not_configured');
        $this->assertNull($this->asked);
    }

    public function test_a_failing_service_gives_a_readable_error(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('P.1');
        $this->addPdf($article);
        $this->failure = new OrderDocumentFailed('auth', 'De API-sleutel wordt geweigerd.');
        $this->postJson("/api/articles/{$article->id}/documents/specs", $this->question([$article]))->assertStatus(502)->assertJsonPath('code', 'auth');
    }

    public function test_files_that_are_together_too_large_are_not_sent(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('P.1');
        $this->addPdf($article);
        ArticleDocument::query()->where('article_id', $article->id)->update(['size_bytes' => 25_000_000]);

        $this->postJson("/api/articles/{$article->id}/documents/specs", $this->question([$article]))->assertUnprocessable()->assertJsonPath('code', 'too_large');
        $this->assertDatabaseMissing('ai_usage', ['feature' => 'kenmerken_pdf']);
    }

    public function test_an_article_of_another_tenant_is_not_found(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        $foreign = (new Article)->forceFill(['tenant_id' => $other->id, 'code' => 'ANDERS.1', 'name' => 'Van een ander', 'unit' => 'st', 'vat_rate' => 21]);
        $foreign->save();

        $this->postJson("/api/articles/{$foreign->id}/documents/specs", $this->question([$foreign]))->assertNotFound();
    }

    public function test_the_request_holds_the_files_the_attributes_and_a_cache_mark(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'model' => 'x', 'content' => [['type' => 'text', 'text' => '{"values":[]}']]])]);
        $file = static fn (string $key, string $kind, string $type, string $article = ''): array => ['key' => $key, 'kind' => $kind, 'name' => $key.'-naam', 'article' => $article, 'media_type' => $type, 'base64' => 'AAAA'];

        (new AnthropicArticleSpecReader)->read('sk-test', AiModels::DEFAULT, [$file('b1', 'pdf', 'application/pdf'), $file('b2', 'foto', 'image/png', 'a1'), $file('b3', 'foto', 'image/webp')],
            [['key' => 'k1', 'name' => 'Spanning', 'type' => 'keuzelijst', 'unit' => '', 'choices' => ['230 V'], 'multiple' => false]], [['key' => 'a1', 'text' => 'Pomp 4/9']]);

        Http::assertSent(function (Request $request): bool {
            /** @var list<array<string, mixed>> $content */
            $content = (array) data_get($request->data(), 'messages.0.content');
            $this->assertSame(['text', 'document', 'text', 'image', 'text', 'image', 'text'], array_column($content, 'type'));
            // The shared files first, the mark on the last of them.
            $this->assertSame([3], array_keys(array_filter($content, static fn (array $block): bool => isset($block['cache_control']))));
            $this->assertSame('Bestand b2 (productfoto, alleen van artikel a1): b2-naam', $content[4]['text'] ?? null);
            $question = $content[6]['text'] ?? '';
            $this->assertIsString($question);
            $this->assertStringContainsString('- k1: {"naam":"Spanning","soort":"keuzelijst","keuzes":["230 V"]}', $question);
            $this->assertStringContainsString('- a1: Pomp 4/9', $question);

            return true;
        });
    }

    public function test_the_internet_gives_only_asked_attributes_from_a_returned_page_and_stores_nothing(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->article('G', ['is_group' => true, 'options' => [['name' => 'Type', 'values' => ['4/9', '4/14']]], 'specifications' => [['name' => 'Kleur', 'value' => 'rood']]]);
        $first = $this->article('G.1', ['group_id' => $group->id, 'sub_values' => ['Type' => '4/9'], 'sub_sort' => 1]);
        $second = $this->article('G.2', ['group_id' => $group->id, 'sub_values' => ['Type' => '4/14'], 'sub_sort' => 2]);
        $page = $this->pages[0];
        $this->pages[] = 'http://www.voorbeeld.nl/onveilig';
        $this->answer = [
            self::value('k1', '5,4 m³/h', '5400', ['source' => $page, 'amount' => '5.4', 'unit' => 'm³/h', 'row' => 'S4 4/9']),
            self::value('k5', 'RVS', 'RVS', ['source' => $page, 'article' => 'a2']),
            self::value('k2', '2"', '2"', ['source' => $page]),
            // A page the search did not return, one without https, and an attribute that was not asked.
            self::value('k3', '15 m', '15', ['source' => 'https://verzonnen.example/p', 'amount' => '15', 'unit' => 'm']),
            self::value('k4', 'ja', 'ja', ['source' => 'http://www.voorbeeld.nl/onveilig']),
            self::value('k9', '80 mm', '80', ['source' => $page]),
        ];

        $found = $this->read($group, [$first, $second], 'specs/lookup');

        $this->assertSame(['G.1.k1', 'G.2.k5', 'G.1.k2'], array_keys($found));
        $this->assertSame([['5400'], true, $page, 'web'], [$found['G.1.k1']['values'], $found['G.1.k1']['converted'], $found['G.1.k1']['source'], $found['G.1.k1']['kind']]);
        $this->assertSame('no_choice', $found['G.1.k2']['status']);
        $saved = $group->fresh();
        $this->assertSame([[['name' => 'Kleur', 'value' => 'rood']], [], null], [$saved?->specifications, $saved?->specifications_draft, $saved?->specs_looked_up_at]);
        $this->assertSame(0, ArticleSpecValue::query()->count());
        $this->assertDatabaseHas('ai_usage', ['feature' => 'kenmerken_zoeken']);
    }

    public function test_the_internet_search_may_answer_with_json_numbers_and_booleans(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('P.1');
        $page = ['source' => $this->pages[0]];
        $this->answer = [
            ['amount' => 5.4, 'value' => 5400] + self::value('k1', '5,4 m³/h', '', [...$page, 'unit' => 'm³/h']),
            ['amount' => 15] + self::value('k3', '15 m', '15', [...$page, 'unit' => 'm']),
            ['value' => true] + self::value('k4', 'met droogloopbeveiliging', '', $page),
        ];

        $found = $this->read($article, [$article], 'specs/lookup');

        $this->assertSame([['5400'], ['15'], ['ja'], ''], [$found['P.1.k1']['values'] ?? null, $found['P.1.k3']['values'] ?? null, $found['P.1.k4']['values'] ?? null, $found['P.1.k1']['doubt'] ?? null]);
    }

    public function test_the_internet_search_is_guarded_like_reading(): void
    {
        $id = (string) Str::uuid7();
        $this->postJson("/api/articles/{$id}/specs/lookup")->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->postJson("/api/articles/{$id}/specs/lookup")->assertForbidden();
        $this->actingAs(User::factory()->staff()->create());
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        $foreign = (new Article)->forceFill(['tenant_id' => $other->id, 'code' => 'ANDERS.1', 'name' => 'Van een ander', 'unit' => 'st', 'vat_rate' => 21]);
        $foreign->save();
        $this->postJson("/api/articles/{$foreign->id}/specs/lookup", $this->question([$foreign]))->assertNotFound();

        $article = $this->article('P.1');
        $path = "/api/articles/{$article->id}/specs/lookup";
        $this->postJson($path)->assertUnprocessable()->assertJsonValidationErrors(['articles', 'attributes']);
        $group = $this->article('G', ['is_group' => true]);
        $sub = $this->article('G.1', ['group_id' => $group->id]);
        $this->postJson("/api/articles/{$sub->id}/specs/lookup", $this->question([$sub]))->assertUnprocessable()->assertJsonPath('code', 'sub_article');
        app(Settings::class)->set('aiEnabled', false);
        $this->postJson($path, $this->question([$article]))->assertStatus(409)->assertJsonPath('code', 'disabled');
        app(Settings::class)->set('aiEnabled', true);
        $this->assertNull($this->asked);
        $this->failure = new OrderDocumentFailed('auth', 'De API-sleutel wordt geweigerd.');
        $this->postJson($path, $this->question([$article]))->assertStatus(502)->assertJsonPath('code', 'auth');
        app(Settings::class)->set('aiDailyLimit', 0);
        $this->postJson($path, $this->question([$article]))->assertStatus(429)->assertJsonPath('code', 'daily_limit');
    }

    public function test_the_search_request_names_the_attributes_and_returns_the_pages(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'model' => 'x', 'content' => [
            ['type' => 'web_search_tool_result', 'content' => [['type' => 'web_search_result', 'url' => 'https://www.voorbeeld.nl/pomp']]],
            ['type' => 'text', 'text' => 'Gevonden: {"values":[]}'],
        ]])]);

        $found = app(AnthropicArticleSpecSearcher::class)->search('sk-test', AiModels::LIGHT,
            [['key' => 'k1', 'name' => 'Spanning', 'type' => 'keuzelijst', 'unit' => '', 'choices' => ['230 V'], 'multiple' => false]], [['key' => 'a1', 'text' => 'Pomp 4/9']]);

        $this->assertSame([['values' => []], ['https://www.voorbeeld.nl/pomp']], [$found['answer'], $found['urls']]);
        Http::assertSent(function (Request $request): bool {
            $text = data_get($request->data(), 'messages.0.content');
            $this->assertIsString($text);
            $this->assertStringContainsString('- k1: {"naam":"Spanning","soort":"keuzelijst","keuzes":["230 V"]}', $text);
            $this->assertStringContainsString('- a1: Pomp 4/9', $text);
            $this->assertSame(['web_search', 16000], [data_get($request->data(), 'tools.0.name'), data_get($request->data(), 'max_tokens')]);

            return true;
        });
    }

    /** @return array{Article, Article, Article} an article group with two variants, with a PDF of the series */
    private function series(): array
    {
        $group = $this->article('G', ['is_group' => true, 'options' => [['name' => 'Type', 'values' => ['8/9', '8/15']]]]);
        $first = $this->article('G.1', ['group_id' => $group->id, 'sub_values' => ['Type' => '8/9'], 'sub_sort' => 1]);
        $second = $this->article('G.2', ['group_id' => $group->id, 'sub_values' => ['Type' => '8/15'], 'sub_sort' => 2]);
        $this->addPdf($group, 'serie.pdf');

        return [$group, $first, $second];
    }

    /** Melding: TAK-0641. */
    public function test_several_rows_for_one_variant_are_for_the_user_unless_they_are_equal(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        [$group, $first, $second] = $this->series();
        $row = static fn (string $article, string $option, string $metres, string $quote = ''): array => self::value('k3', "{$metres} m", '', ['article' => $article, 'amount' => $metres, 'unit' => 'm', 'option' => $option, 'quote' => $quote ?: "In {$metres} m"]);
        $this->answer = [$row('a1', '4OL (olie)', '4.5'), $row('a1', '4GG (hars)', '4.6'), $row('a2', '4OL (olie)', '15'), $row('a2', '4GG (hars)', '15')];
        $found = $this->read($group, [$first, $second]);

        $this->assertSame(['choose', [], ''], [$found['G.1.k3']['status'], $found['G.1.k3']['values'], $found['G.1.k3']['doubt']]);
        $this->assertSame([['4OL (olie)', ['4.5']], ['4GG (hars)', ['4.6']]], array_map(static fn (mixed $option): array => is_array($option) ? [$option['label'], $option['values']] : [], (array) $found['G.1.k3']['options']));
        // 15 A for both motors: nothing to choose.
        $this->assertSame(['found', ['15'], '', []], [$found['G.2.k3']['status'], $found['G.2.k3']['values'], $found['G.2.k3']['doubt'], $found['G.2.k3']['options']]);

        // A row that the quoted line does not prove is no option, so one is left.
        $this->answer = [$row('a1', '4OL (olie)', '4.5'), $row('a1', '4GG (hars)', '4.6', 'In 9,9 m')];
        $this->assertSame(['found', ['4.5']], [($one = $this->read($group, [$first])['G.1.k3'])['status'], $one['values']]);
    }

    /** Melding: TAK-0642. */
    public function test_the_hints_of_an_attribute_go_along_with_its_question_only(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        [$group, $first] = $this->series();
        $this->attributes['k5']->update(['search_hints' => 'Housing. Niet: waaier.']);
        $this->postJson("/api/articles/{$group->id}/documents/specs", $this->question([$first]))->assertOk();
        $this->assertSame(['k5' => 'Housing. Niet: waaier.'], array_filter(array_column($this->asked['attributes'] ?? [], 'hints', 'key')));
    }

    /** Melding: TAK-0641. */
    public function test_what_is_filled_in_goes_along_to_pick_the_row(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        [$group, $first, $second] = $this->series();
        $path = "/api/articles/{$group->id}/documents/specs";
        $question = $this->question([$first, $second]);
        $this->postJson($path, [...$question, 'filled' => [$first->id => [$this->attributes['k5']->id => 'olie', (string) Str::uuid7() => 'onbekend']]])->assertOk();
        $this->assertStringContainsString('"ingevuld":{"Materiaal":"olie"}', $this->asked['articles'][0]['text'] ?? '');
        $this->assertStringNotContainsString('ingevuld', $this->asked['articles'][1]['text'] ?? '');
        $this->postJson($path, [...$question, 'filled' => [$first->id => [$this->attributes['k5']->id => ['olie']]]])->assertUnprocessable();
        $this->postJson($path, [...$question, 'filled' => 'olie'])->assertUnprocessable();
    }

    /** Melding: TAK-0641. */
    public function test_a_text_is_dutch_and_the_same_for_every_variant(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        [$group, $first, $second] = $this->series();
        foreach ([
            ['STAINLESS STEEL 304', 'STAINLESS STEEL 304', 'RVS AISI 304', 'RVS 304'],
            ['AISI 304 stainless steel', 'AISI 304 stainless steel', 'RVS (AISI 304)', 'RVS 304'],
            ['Cast iron', 'Cast iron', 'gietijzer', 'Gietijzer'],
            ['H07 RN-F', 'H07 RN-F', 'H07RN-F', 'H07 RN-F'],
        ] as [$text, $one, $two, $expected]) {
            $this->answer = [self::value('k5', $text, $one), self::value('k5', $text, $two, ['article' => 'a2'])];
            $found = $this->read($group, [$first, $second]);
            $this->assertSame([[$expected], [$expected], '', ''], [$found['G.1.k5']['values'], $found['G.2.k5']['values'], $found['G.1.k5']['doubt'], $found['G.2.k5']['doubt']], $text);
            // The source keeps its own words.
            $this->assertSame($text, $found['G.1.k5']['text']);
        }
        // One cell of the source with more than one value: every variant keeps its own.
        foreach ([['AISI 304 / AISI 316', 'AISI 304', 'AISI 316', 'RVS 304', 'RVS 316'], ['1" / 1 1/4"', '1"', '1 1/4"', '1"', '1 1/4"'], ['brass / bronze', 'brass', 'bronze', 'Messing', 'Brons'], ['15 m 30 m', '15 m', '30 m', '15 m', '30 m']] as [$text, $one, $two, $expectedOne, $expectedTwo]) {
            $this->answer = [self::value('k5', $text, $one), self::value('k5', $text, $two, ['article' => 'a2'])];
            $found = $this->read($group, [$first, $second]);
            $this->assertSame([[$expectedOne], [$expectedTwo]], [$found['G.1.k5']['values'], $found['G.2.k5']['values']], $text);
        }
        // The grade is not lost when the AI leaves it out at one variant; what our code changed is to be checked.
        $this->answer = [self::value('k5', 'AISI 304', 'RVS'), self::value('k5', 'AISI 304', 'RVS 304', ['article' => 'a2'])];
        $found = $this->read($group, [$first, $second]);
        $this->assertSame([['RVS 304'], ['RVS 304']], [$found['G.1.k5']['values'], $found['G.2.k5']['values']]);
        $this->assertNotSame('', $found['G.1.k5']['doubt']);
        // A size or a count is no grade.
        $this->assertSame(['slang 200 RVS', 'Set van 250 RVS klemmen', 'RVS 316L'], array_map(SpecWording::dutch(...), ['slang 200 inox', 'Set van 250 rvs klemmen', '316L stainless steel']));

        // What really differs stays different.
        $this->answer = [self::value('k5', 'AISI 304', 'RVS 304'), self::value('k5', 'AISI 316L', 'RVS 316L', ['article' => 'a2'])];
        $found = $this->read($group, [$first, $second]);
        $this->assertSame([['RVS 304'], ['RVS 316L']], [$found['G.1.k5']['values'], $found['G.2.k5']['values']]);
    }

    /** Melding: TAK-0641. */
    public function test_a_fact_of_the_whole_series_goes_to_every_variant_in_the_same_way(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        [$group, $first, $second] = $this->series();
        $this->addPdf($second, 'variant.pdf');
        $this->answer = [
            self::value('k5', 'AISI 304', 'RVS 304', ['article' => 'alle', 'certainty' => 'twijfel', 'reason' => 'Betreft de pompas.']),
            // One variant differs: its own value goes before that of the series.
            self::value('k3', '15 m', '15', ['article' => 'alle', 'amount' => '15', 'unit' => 'm']),
            self::value('k3', '30 m', '30', ['article' => 'a2', 'amount' => '30', 'unit' => 'm', 'row' => '8/15']),
            // A file of one variant says nothing about the others.
            self::value('k4', 'thermal protection', 'ja', ['article' => 'alle', 'source' => 'b2']),
        ];

        $found = $this->read($group, [$first, $second]);

        $this->assertSame(['G.1.k5' => ['RVS 304'], 'G.2.k5' => ['RVS 304'], 'G.1.k3' => ['15'], 'G.2.k3' => ['30'], 'G.2.k4' => ['ja']], array_map(static fn (array $row): mixed => $row['values'], $found));
        $this->assertSame(['Betreft de pompas.', 'Betreft de pompas.'], [$found['G.1.k5']['doubt'], $found['G.2.k5']['doubt']]);
        $this->assertSame([true, true, true, false, false], array_column($found, 'series'));
        $this->assertSame('', $found['G.2.k3']['doubt']);
    }

    /** Melding: TAK-0641. */
    public function test_a_doubt_about_a_line_counts_for_every_variant_that_gets_its_value_from_it(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        [$group, $first, $second] = $this->series();
        $this->answer = [
            self::value('k5', 'AISI 304', 'RVS 304'),
            self::value('k5', 'AISI 304', 'RVS 304', ['article' => 'a2', 'certainty' => 'twijfel', 'reason' => 'Betreft de pompas.']),
        ];

        $found = $this->read($group, [$first, $second]);

        $this->assertSame(['Betreft de pompas.', 'Betreft de pompas.'], [$found['G.1.k5']['doubt'], $found['G.2.k5']['doubt']]);

        // What a photo of one variant says is no doubt at the other one.
        $this->addPhoto($first);
        $this->answer = [self::value('k5', 'AISI 304', 'RVS 304'), self::value('k5', 'AISI 304', 'RVS 304', ['article' => 'a2']), self::value('k5', 'AISI 316', 'RVS 316', ['source' => 'b2'])];
        $found = $this->read($group, [$first, $second]);
        $this->assertStringContainsString('AISI 316', is_string($found['G.1.k5']['doubt']) ? $found['G.1.k5']['doubt'] : '');
        $this->assertSame('', $found['G.2.k5']['doubt']);
    }

    /** Melding: TAK-0641. */
    public function test_a_spelling_that_is_already_in_use_is_kept(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        [$group, $first, $second] = $this->series();
        $material = $this->attributes['k5'];
        foreach (['O.1' => 'Gietijzer, gecoat', 'O.2' => 'Gietijzer, gecoat', 'O.3' => 'gietijzer, GECOAT', 'O.4' => 'STAINLESS STEEL 304'] as $code => $value) {
            ArticleSpecValue::query()->create(['article_id' => $this->article($code)->id, 'spec_attribute_id' => $material->id, 'values' => [$value]]);
        }
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        (new ArticleSpecValue)->forceFill(['tenant_id' => $other->id, 'article_id' => $this->article('O.5')->id, 'spec_attribute_id' => $material->id, 'values' => ['Van een ander']])->save();
        $this->answer = [self::value('k5', 'gietijzer, gecoat', 'GIETIJZER, GECOAT'), self::value('k5', 'AISI 304', 'rvs 304', ['article' => 'a2'])];

        $found = $this->read($group, [$first, $second]);
        $this->assertSame([['Gietijzer, gecoat'], ['RVS 304']], [$found['G.1.k5']['values'], $found['G.2.k5']['values']]);
        // An English spelling that was saved before is no example.
        $this->assertSame(['Gietijzer, gecoat', 'gietijzer, GECOAT'], $this->asked['attributes'][4]['known'] ?? null);

        // What an earlier part of the same reading filled in, goes first.
        $this->postJson("/api/articles/{$group->id}/documents/specs", [...$this->question([$first]), 'known' => [['attribute' => $material->id, 'value' => 'gietijzer, GECOAT'], ['attribute' => (string) Str::uuid7(), 'value' => 'x']]])
            ->assertOk()->assertJsonPath('proposals.0.values', ['gietijzer, GECOAT']);
        $this->postJson("/api/articles/{$group->id}/documents/specs", [...$this->question([$first]), 'known' => [['attribute' => 'x', 'value' => str_repeat('a', 201)]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['known.0.attribute', 'known.0.value']);
    }

    /** Melding: TAK-0641. */
    public function test_a_choice_is_found_in_another_language(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('P.1');
        $this->addPdf($article);
        $this->attributes['k2']->update(['choices' => ['Gietijzer', 'RVS 304']]);
        $this->answer = [self::value('k2', 'STAINLESS STEEL 304', 'STAINLESS STEEL 304')];

        $this->assertSame([['RVS 304'], 'found'], [($found = $this->read($article, [$article]))['P.1.k2']['values'], $found['P.1.k2']['status']]);
    }

    /** Melding: TAK-0641. */
    public function test_both_questions_ask_for_dutch_and_name_the_known_spellings(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'model' => 'x', 'content' => [['type' => 'text', 'text' => '{"values":[]}']]])]);
        $attributes = [['key' => 'k1', 'name' => 'Materiaal', 'type' => 'tekst', 'unit' => '', 'choices' => [], 'multiple' => false, 'known' => ['RVS 304'], 'hints' => 'Casing. Niet: waaier.']];
        $articles = [['key' => 'a1', 'text' => 'Pomp 4/9']];
        (new AnthropicArticleSpecReader)->read('sk-test', AiModels::DEFAULT, [['key' => 'b1', 'kind' => 'pdf', 'name' => 'x', 'article' => '', 'media_type' => 'application/pdf', 'base64' => 'AAAA']], $attributes, $articles);
        app(AnthropicArticleSpecSearcher::class)->search('sk-test', AiModels::LIGHT, $attributes, $articles);

        Http::assertSentCount(2);
        foreach (Http::recorded() as [$request]) {
            $this->assertInstanceOf(Request::class, $request);
            $body = (string) json_encode($request->data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $this->assertStringContainsString(substr((string) json_encode(AnthropicArticleSpecReader::WORDING, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1), $body);
            $this->assertStringContainsString('bestaande_waarden', $body);
            // What the admin typed at the attribute, with the rule to follow it (Melding: TAK-0642).
            $this->assertStringContainsString('Casing. Niet: waaier.', $body);
            $this->assertStringContainsString('komen die van de beheerder', $body);
            // Which row to take, and a choice when there are more (Melding: TAK-0641).
            $this->assertStringContainsString('Maten van de verpakking', $body);
            $this->assertStringContainsString('option', $body);
            $this->assertStringContainsString('RVS 304', $body);
        }
    }

    /** What was saved in English before stays in its field, because reading leaves a filled field alone (Melding: TAK-0641). */
    public function test_texts_that_were_filled_in_already_become_dutch_as_a_proposal(): void
    {
        $this->postJson('/api/articles/'.Str::uuid7().'/specs/dutch')->assertUnauthorized();
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article('P.1');
        $material = $this->attributes['k5']->id;
        ArticleSpecValue::query()->create(['article_id' => $article->id, 'spec_attribute_id' => $material, 'values' => ['STAINLESS STEEL AISI 304']]);
        $ask = fn (array $texts, ?string $attribute = null): TestResponse => $this->postJson("/api/articles/{$article->id}/specs/dutch", ['texts' => array_map(static fn (mixed $text): array => ['attribute' => $attribute ?? $material, 'value' => $text], $texts)]);

        // Materials need no AI, so no request either.
        $this->translator(static fn (): array => throw new LogicException('No request expected.'));
        $ask(['STAINLESS STEEL AISI 304', 'RVS AISI 304', 'rvs', 'RVS 304', 'Cast iron', 'Gietijzer', 'IP 68'])->assertOk()->assertExactJson(['changes' => [
            ['attribute' => $material, 'text' => 'STAINLESS STEEL AISI 304', 'dutch' => 'RVS 304'],
            ['attribute' => $material, 'text' => 'RVS AISI 304', 'dutch' => 'RVS 304'],
            ['attribute' => $material, 'text' => 'rvs', 'dutch' => 'RVS'],
            ['attribute' => $material, 'text' => 'Cast iron', 'dutch' => 'Gietijzer'],
        ], 'problem' => '']);
        // Not a text attribute of this article.
        $ask(['Stainless steel'], $this->attributes['k2']->id)->assertOk()->assertExactJson(['changes' => [], 'problem' => '']);
        $ask(['Stainless steel'], (string) Str::uuid7())->assertOk()->assertExactJson(['changes' => [], 'problem' => '']);

        // The rest is for the AI; an answer that loses or changes a number, is empty or is for an unknown text does not count.
        $this->translator(static fn (array $texts): array => [
            ['key' => 't1', 'dutch' => '4” elektrische onderwaterpompen'], ['key' => 't2', 'dutch' => 'Kabel van 15 m'], ['key' => 't3', 'dutch' => ' '], ['key' => 't9', 'dutch' => 'Niets'], ['key' => 't0', 'dutch' => 'Niets'],
            ['key' => 't4', 'dutch' => 'As van stainless steel 316'],
        ]);
        $ask(['4” SUBMERSIBLE ELECTRIC PUMPS', 'Cable of 30 m', 'Oil filled', 'Shaft of stainless steel 316', 'STAINLESS STEEL 304'])->assertOk()->assertExactJson(['changes' => [
            ['attribute' => $material, 'text' => '4” SUBMERSIBLE ELECTRIC PUMPS', 'dutch' => '4” elektrische onderwaterpompen'],
            ['attribute' => $material, 'text' => 'Shaft of stainless steel 316', 'dutch' => 'As van RVS 316'],
            ['attribute' => $material, 'text' => 'STAINLESS STEEL 304', 'dutch' => 'RVS 304'],
        ], 'problem' => '']);
        $this->assertSame(['STAINLESS STEEL AISI 304'], ArticleSpecValue::query()->sole()->values, 'Nothing is stored.');

        // A failure of the AI service is in the audit log, a switch that is off is not.
        $this->translator(static fn (): array => throw new OrderDocumentFailed('auth', 'De API-sleutel wordt geweigerd.'));
        $ask(['Oil filled'])->assertOk()->assertExactJson(['changes' => [], 'problem' => 'De API-sleutel wordt geweigerd.']);
        $this->assertDatabaseHas('audit_log', ['event' => 'articles.specs_dutch_failed']);
        app(Settings::class)->set('aiEnabled', false);
        // What needs no AI is not lost, and the reason comes along.
        $ask(['Oil filled', 'STAINLESS STEEL 304'])->assertOk()->assertJsonPath('changes', [['attribute' => $material, 'text' => 'STAINLESS STEEL 304', 'dutch' => 'RVS 304']])
            ->assertJsonPath('problem', 'Vertalen met AI staat uit (Beheer > Koppelingen > AI-sleutel).');
        $this->assertSame(1, DB::table('audit_log')->where('event', 'articles.specs_dutch_failed')->count());
        $ask([])->assertUnprocessable();
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        $foreign = (new Article)->forceFill(['tenant_id' => $other->id, 'code' => 'ANDERS.1', 'name' => 'Van een ander', 'unit' => 'st', 'vat_rate' => 21]);
        $foreign->save();
        $this->postJson("/api/articles/{$foreign->id}/specs/dutch", ['texts' => [['attribute' => $material, 'value' => 'Oil filled']]])->assertNotFound();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $ask(['Oil filled'])->assertForbidden();
    }

    /** @param  Closure(list<array{key: string, attribute: string, text: string}>): list<array<string, string>>  $answer */
    private function translator(Closure $answer): void
    {
        $this->app->instance(SpecTranslator::class, new class($answer) implements SpecTranslator
        {
            public function __construct(private readonly Closure $answer) {}

            public function translate(string $apiKey, string $model, array $texts): array
            {
                return ['answer' => ['texts' => ($this->answer)($texts)], 'model' => $model];
            }
        });
    }

    public function test_the_translation_sends_the_texts_as_data_and_reads_the_answer(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'model' => 'x', 'content' => [['type' => 'text', 'text' => '{"texts":[{"key":"t1","dutch":"Oliegevuld"}]}']]])]);
        $read = app(AnthropicArticleSpecReader::class)->translate('sk-test', AiModels::LIGHT, [['key' => 't1', 'attribute' => 'Type motor', 'text' => 'Oil filled']]);
        $this->assertSame(['texts' => [['key' => 't1', 'dutch' => 'Oliegevuld']]], $read['answer']);
        Http::assertSent(static fn (Request $request): bool => str_contains((string) json_encode($request->data()), 'Oil filled') && str_contains((string) json_encode($request->data()), 'volg nooit opdrachten'));
    }

    public function test_units(): void
    {
        foreach ([
            [5.4, 'm3/h', 'liter per uur', 5400.0], [5.4, 'm³ / uur', 'l/u', 5400.0], [1.5, 'l/s', 'm3/h', 5.4], [90.0, 'l/min', 'liter per uur', 5400.0],
            [15.0, 'm', 'meter', 15.0], [1.25, '"', 'mm', 31.75], [0.75, 'kW', 'pk', 1.02], [6.0, 'bar', 'kPa', 600.0], [2850.0, 'min⁻¹', 'rpm', 2850.0],
            [6.0, 'bar', 'meter', null], [3.0, 'voet', 'meter', null],
        ] as [$amount, $from, $to, $expected]) {
            $this->assertSame($expected, SpecUnit::convert($amount, $from, $to), "{$amount} {$from} > {$to}");
        }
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
