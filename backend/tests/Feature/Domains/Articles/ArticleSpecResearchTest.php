<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\Brand;
use App\Domains\Articles\Specs\ArticleSpecResearch;
use App\Domains\Articles\Specs\ArticleSpecResearcher;
use App\Domains\Articles\Specs\LookupArticleSpecsJob;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Looking up free specifications on the internet in bulk with the organisation's AI: only what a page from the search results
 * proves is added, own specifications are never overwritten, and the failures are readable.
 */
final class ArticleSpecResearchTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /** @var array<mixed> */
    public array $answer = [];

    /** @var list<string> */
    public array $urls = ['https://www.bosta.com/p/pgp-ultra'];

    public ?OrderDocumentFailed $failure = null;

    public ?\RuntimeException $crash = null;

    /** @var list<array{label: string, value: string}> */
    public array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $test = $this;
        $this->app->instance(ArticleSpecResearcher::class, new class($test) implements ArticleSpecResearcher
        {
            public function __construct(private readonly ArticleSpecResearchTest $test) {}

            public function research(string $apiKey, string $model, array $fields): array
            {
                $this->test->sent = $fields;
                if ($this->test->crash !== null) {
                    throw $this->test->crash;
                }
                if ($this->test->failure !== null) {
                    throw $this->test->failure;
                }

                return ['answer' => $this->test->answer, 'urls' => $this->test->urls, 'model' => $model];
            }
        });
        $settings = app(Settings::class);
        $settings->set('anthropicApiKey', 'sk-ant-test-0000000000000000');
        $settings->set('aiEnabled', true);
    }

    /** @param array<string, mixed> $extra */
    private function article(array $extra = []): Article
    {
        $article = new Article;
        $article->forceFill([...['code' => 'ZOEK.1', 'name' => 'Sproeier', 'unit' => 'st', 'vat_rate' => 21], ...$extra])->save();

        return $article;
    }

    /** @return array{added: list<array{name: string, value: string, source: string, quote: string}>, skipped: int, model: string} */
    private function lookup(Article $article): array
    {
        return app(ArticleSpecResearch::class)->lookup(Article::query()->findOrFail($article->id));
    }

    public function test_only_proven_new_specifications_from_returned_pages_are_added(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $brand = new Brand;
        $brand->forceFill(['code' => 'HU', 'name' => 'Hunter', 'sort' => 1])->save();
        $article = $this->article(['specifications' => [['name' => 'Materiaal', 'value' => 'Messing']], 'ean' => '8712345678906', 'main_group_id' => $brand->id]);
        $this->answer = ['specifications' => [
            ['name' => 'Werkdruk', 'value' => '6 bar', 'source' => 'https://www.bosta.com/p/pgp-ultra', 'quote' => 'Werkdruk 6 bar'],
            ['name' => 'Materiaal', 'value' => 'Kunststof', 'source' => 'https://www.bosta.com/p/pgp-ultra', 'quote' => 'Materiaal kunststof'],
            ['name' => 'Debiet', 'value' => '12 m3/h', 'source' => 'https://www.bosta.com/p/pgp-ultra', 'quote' => 'Debiet 10 m3/h'],
            ['name' => 'Gewicht', 'value' => '2 kg', 'source' => 'https://verzonnen.example/p', 'quote' => 'Gewicht 2 kg'],
            ['name' => 'Kleur', 'value' => 'Blauw', 'source' => 'http://www.bosta.com/p/pgp-ultra', 'quote' => 'Kleur blauw'],
        ]];

        $result = $this->lookup(Article::query()->findOrFail($article->id));
        $this->assertSame([[['name' => 'Werkdruk', 'value' => '6 bar', 'source' => 'https://www.bosta.com/p/pgp-ultra', 'quote' => 'Werkdruk 6 bar']], 4], [$result['added'], $result['skipped']]);

        // S-04: the found specification is a draft with source and quote, not yet in the specifications of the shop.
        $saved = Article::query()->findOrFail($article->id);
        $this->assertSame([['name' => 'Materiaal', 'value' => 'Messing']], $saved->specifications);
        $this->assertEquals([['name' => 'Werkdruk', 'value' => '6 bar', 'source' => 'https://www.bosta.com/p/pgp-ultra', 'quote' => 'Werkdruk 6 bar']], $saved->specifications_draft);

        // A second lookup does not add the same name again while it waits for a check.
        $this->assertSame([], $this->lookup($article)['added']);
        $this->assertCount(1, Article::query()->findOrFail($article->id)->specifications_draft);
        $this->assertDatabaseHas('ai_usage', ['feature' => 'kenmerken_zoeken']);
        $this->assertContains(['label' => 'Merk', 'value' => 'Hunter'], $this->sent);
        $this->assertContains(['label' => 'EAN', 'value' => '8712345678906'], $this->sent);
    }

    public function test_an_insecure_page_is_never_a_source(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $this->urls = ['http://www.bosta.com/p/x'];
        $this->answer = ['specifications' => [['name' => 'Werkdruk', 'value' => '6 bar', 'source' => 'http://www.bosta.com/p/x', 'quote' => 'Werkdruk 6 bar']]];

        $this->assertSame([[], 1], [$this->lookup($article)['added'], $this->lookup($article)['skipped']]);
    }

    public function test_the_supplier_number_goes_along(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $supplier = $this->supplier('Bosta');
        (new ArticleSupplier)->forceFill(['article_id' => $article->id, 'supplier_id' => $supplier->id, 'supplier_sku' => 'PGP-04'])->save();

        $this->lookup(Article::query()->findOrFail($article->id));
        $this->assertContains(['label' => 'Artikelnummer van de leverancier', 'value' => 'PGP-04'], $this->sent);
    }

    public function test_a_bulk_round_looks_up_articles_without_specifications_once(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $first = $this->article(['code' => 'BULK.1']);
        $second = $this->article(['code' => 'BULK.2']);
        $this->article(['code' => 'BULK.3', 'specifications' => [['name' => 'Materiaal', 'value' => 'Messing']]]);
        $this->article(['code' => 'BULK.4', 'archived_at' => now()]);
        $this->answer = ['specifications' => [['name' => 'Werkdruk', 'value' => '6 bar', 'source' => 'https://www.bosta.com/p/pgp-ultra', 'quote' => 'Werkdruk 6 bar']]];

        $this->getJson('/api/articles/spec-lookup-run')->assertOk()->assertJsonPath('state', 'idle')->assertJsonPath('pending', 2);
        $this->postJson('/api/articles/spec-lookup-run', ['limit' => 1])->assertStatus(202);
        $this->getJson('/api/articles/spec-lookup-run')->assertOk()
            ->assertJsonPath('state', 'done')->assertJsonPath('total', 1)->assertJsonPath('done', 1)->assertJsonPath('added', 1)->assertJsonPath('pending', 1);
        $this->assertNotNull(Article::query()->findOrFail($first->id)->specs_looked_up_at);
        $this->assertNull(Article::query()->findOrFail($second->id)->specs_looked_up_at);

        // The next round takes the rest; a finished round can be followed by a new one, an empty one is done at once.
        $this->postJson('/api/articles/spec-lookup-run')->assertStatus(202);
        $this->getJson('/api/articles/spec-lookup-run')->assertJsonPath('total', 1)->assertJsonPath('pending', 0);
        $this->postJson('/api/articles/spec-lookup-run')->assertStatus(202);
        $this->getJson('/api/articles/spec-lookup-run')->assertJsonPath('state', 'done')->assertJsonPath('total', 0);
    }

    public function test_a_bulk_round_stops_when_the_ceiling_is_reached_and_leaves_the_rest_for_later(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $this->article(['code' => 'CAP.1']);
        $this->article(['code' => 'CAP.2']);
        app(Settings::class)->set('descriptionBulkDailyItems', 1);
        $this->answer = ['specifications' => []];

        $this->postJson('/api/articles/spec-lookup-run')->assertStatus(202);
        $status = $this->getJson('/api/articles/spec-lookup-run')->assertOk();
        $status->assertJsonPath('state', 'stopped')->assertJsonPath('reason', 'daily_limit')->assertJsonPath('failed', 1)->assertJsonPath('pending', 1);
    }

    public function test_a_bulk_round_does_not_use_the_general_ai_ceiling(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $bulk = $this->article(['code' => 'GEN.1']);
        app(Settings::class)->set('aiDailyLimit', 0);
        $this->answer = ['specifications' => []];

        $this->postJson('/api/articles/spec-lookup-run', ['limit' => 1])->assertStatus(202);
        $this->getJson('/api/articles/spec-lookup-run')->assertJsonPath('state', 'done')->assertJsonPath('failed', 0);
        $this->assertNotNull(Article::query()->findOrFail($bulk->id)->specs_looked_up_at);
    }

    public function test_the_lookup_uses_the_model_of_the_setting_related_ai_model(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article(['code' => 'MOD.1']);
        $this->answer = ['specifications' => []];
        $this->assertSame(AiModels::LIGHT, $this->lookup($article)['model']);

        app(Settings::class)->set('relatedAiModel', 'claude-haiku-5-5');
        $this->assertSame('claude-haiku-5-5', $this->lookup($article)['model']);
    }

    public function test_an_article_that_crashes_is_marked_so_it_does_not_come_first_again(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $crashing = $this->article(['code' => 'CRASH.1']);
        $this->article(['code' => 'CRASH.2']);
        $this->crash = new \RuntimeException('unexpected payload');

        $this->postJson('/api/articles/spec-lookup-run', ['limit' => 1])->assertStatus(202);
        $this->getJson('/api/articles/spec-lookup-run')->assertJsonPath('failed', 1)->assertJsonPath('pending', 1);
        $this->assertNotNull(Article::query()->findOrFail($crashing->id)->specs_looked_up_at);
    }

    public function test_the_round_can_be_stopped_and_only_one_runs_at_a_time(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $this->article(['code' => 'ONE.1']);
        Queue::fake();

        $this->postJson('/api/articles/spec-lookup-run')->assertStatus(202)->assertJsonPath('state', 'running');
        $this->postJson('/api/articles/spec-lookup-run')->assertStatus(409)->assertJsonPath('code', 'already_running');
        $this->postJson('/api/articles/spec-lookup-run/stop')->assertOk()->assertJsonPath('state', 'stopped');
        Queue::assertPushed(LookupArticleSpecsJob::class, 1);
    }

    public function test_a_round_without_progress_for_half_an_hour_can_be_replaced(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $this->article(['code' => 'ONE.1']);
        Queue::fake();

        $this->postJson('/api/articles/spec-lookup-run')->assertStatus(202);
        $this->travel(31)->minutes();
        $this->postJson('/api/articles/spec-lookup-run')->assertStatus(202)->assertJsonPath('state', 'running');
    }

    public function test_bulk_routes_need_the_right(): void
    {
        $this->postJson('/api/articles/spec-lookup-run')->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/articles/spec-lookup-run')->assertForbidden();
        $this->postJson('/api/articles/spec-lookup-run/stop')->assertForbidden();
    }
}
