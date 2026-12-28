<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Seo\SeoSuggester;
use App\Domains\Webshop\Seo\SeoSuggestion;
use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The AI concept of keywords and search engine description (TAK-0039): nothing is saved, the answer is cleaned, and the
 * failures are readable.
 */
final class SeoSuggestionTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<mixed> */
    public array $answer = [];

    public ?OrderDocumentFailed $failure = null;

    /** @var array<string, mixed> What the service was asked. */
    public array $facts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $test = $this;
        $this->app->instance(SeoSuggester::class, new class($test) implements SeoSuggester
        {
            public function __construct(private readonly SeoSuggestionTest $test) {}

            public function suggest(string $apiKey, string $model, array $facts): array
            {
                $this->test->facts = $facts;
                if ($this->test->failure !== null) {
                    throw $this->test->failure;
                }

                return ['answer' => $this->test->answer, 'model' => $model];
            }
        });
        $settings = app(Settings::class);
        $settings->set('anthropicApiKey', 'sk-ant-test-0000000000000000');
        $settings->set('aiEnabled', true);
        $settings->set('modules', ['webshop' => true]);
    }

    private function article(): Article
    {
        $article = new Article;
        $article->forceFill(['code' => 'SEO.1', 'name' => 'Druppelaar', 'unit' => 'st', 'vat_rate' => 21])->save();

        return $article;
    }

    public function test_rights_and_unknown_article(): void
    {
        $id = (string) Str::uuid7();
        $this->postJson("/api/webshop/articles/{$id}/seo-suggestion")->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson("/api/webshop/articles/{$id}/seo-suggestion")->assertForbidden();
        $this->actingAs(User::factory()->staff()->create());
        $this->postJson("/api/webshop/articles/{$id}/seo-suggestion")->assertNotFound();
    }

    public function test_a_concept_is_returned_cleaned_and_nothing_is_saved(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        (new ShopArticleTerms)->forceFill(['article_id' => $article->id, 'keywords' => 'druppelen, slang'])->save();
        $this->answer = [
            'keywords' => ['Slang', 'druppelslang', 'Druppelaar', 'tuinbewatering, set', ''],
            'description' => str_repeat('Druppelaar voor tuin ', 12),
        ];

        $response = $this->postJson("/api/webshop/articles/{$article->id}/seo-suggestion")->assertOk();

        $response->assertJsonPath('keywords', 'druppelen, slang, druppelslang, tuinbewatering set');
        $response->assertJsonPath('added', ['druppelslang', 'tuinbewatering set']);
        $description = $response->json('seo_description');
        $this->assertIsString($description);
        $this->assertLessThanOrEqual(160, mb_strlen($description));
        $this->assertSame('druppelen, slang', ShopArticleTerms::query()->where('article_id', $article->id)->value('keywords'));
    }

    public function test_title_brand_and_product_text_are_proposed_from_the_facts_only(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $article->forceFill(['name' => 'Druppelaar Netafim 2 l/u', 'description' => 'Korte tekst.'])->save();
        $this->answer = ['keywords' => [], 'title' => str_repeat('Druppelaar ', 9), 'description' => '', 'brand' => 'netafim', 'product_text' => "<b>Eerste</b>  alinea.\n\nTweede\nalinea."];

        $this->postJson("/api/webshop/articles/{$article->id}/seo-suggestion")->assertOk()
            ->assertJsonPath('seo_title', rtrim(str_repeat('Druppelaar ', 6)))->assertJsonPath('brand', 'netafim')
            ->assertJsonPath('product_text', "Eerste alinea.\n\nTweede alinea.");
        $this->assertSame(true, $this->wantsText());
        $this->assertNull(ShopArticleTerms::query()->where('article_id', $article->id)->first());

        // A brand the facts do not name is invented, and a long enough product text needs no draft.
        $this->answer['brand'] = 'Neta';
        $article->forceFill(['description' => str_repeat('woord ', 30)])->save();
        $this->postJson("/api/webshop/articles/{$article->id}/seo-suggestion")->assertOk()->assertJsonPath('brand', '')->assertJsonPath('product_text', '');
        $this->assertSame(false, $this->wantsText());
    }

    public function test_a_sub_article_reads_what_it_takes_over_from_its_group(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = new Article;
        $group->forceFill(['code' => 'GRP', 'name' => 'Slang', 'unit' => 'm', 'vat_rate' => 21, 'is_group' => true, 'description' => str_repeat('groepstekst ', 40)])->save();
        (new ShopArticleTerms)->forceFill(['article_id' => $group->id, 'brand' => 'Rivulis', 'seo_description' => 'Slang voor de tuin.'])->save();
        $article = $this->article();
        $article->forceFill(['group_id' => $group->id])->save();

        $this->getJson("/api/webshop/articles/{$article->id}/terms")->assertOk()
            ->assertJsonPath('brand', '')->assertJsonPath('inherited.brand', 'Rivulis')->assertJsonPath('inherited.seo_description', 'Slang voor de tuin.');
        $this->getJson("/api/webshop/articles/{$group->id}/terms")->assertOk()->assertJsonPath('inherited', null);
        $this->postJson("/api/webshop/articles/{$article->id}/seo-suggestion")->assertOk();
        $this->assertSame('Rivulis', $this->facts['brand']);
        $this->assertFalse($this->facts['wants_text']);
    }

    public function test_off_or_not_set_up_or_failing_ai_is_readable(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $settings = app(Settings::class);
        $settings->set('aiEnabled', false);
        $this->postJson("/api/webshop/articles/{$article->id}/seo-suggestion")->assertStatus(409);
        $settings->set('aiEnabled', true);
        $this->failure = new OrderDocumentFailed('api_error', 'AI is even niet bereikbaar.', 502);
        $this->postJson("/api/webshop/articles/{$article->id}/seo-suggestion")->assertStatus(502);
    }

    public function test_clean_cuts_the_description_at_a_whole_word(): void
    {
        $result = SeoSuggestion::clean(['keywords' => [], 'description' => str_repeat('woord ', 40)], '', 'X');
        $this->assertLessThanOrEqual(160, mb_strlen($result['seo_description']));
        $this->assertStringEndsWith('woord', $result['seo_description']);
    }

    /** Whether the last request asked for a product text. */
    private function wantsText(): mixed
    {
        return $this->facts['wants_text'] ?? null;
    }
}
