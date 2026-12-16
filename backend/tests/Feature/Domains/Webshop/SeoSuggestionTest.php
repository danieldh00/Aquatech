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

    protected function setUp(): void
    {
        parent::setUp();
        $test = $this;
        $this->app->instance(SeoSuggester::class, new class($test) implements SeoSuggester
        {
            public function __construct(private readonly SeoSuggestionTest $test) {}

            public function suggest(string $apiKey, string $model, array $facts): array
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
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->postJson("/api/webshop/articles/{$id}/seo-suggestion")->assertNotFound();
    }

    public function test_a_concept_is_returned_cleaned_and_nothing_is_saved(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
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

    public function test_off_or_not_set_up_or_failing_ai_is_readable(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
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
}
