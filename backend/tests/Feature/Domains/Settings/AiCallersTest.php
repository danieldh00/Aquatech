<?php

namespace Tests\Feature\Domains\Settings;

use App\Domains\Articles\Specs\AnthropicArticleSpecReader;
use App\Domains\Purchasing\Documents\AnthropicOrderDocumentReader;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Settings\AiModels;
use App\Domains\Webshop\Seo\AnthropicSeoSuggester;
use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The AI calls with a structured answer outside the planner: every call sets its effort, and an answer that the service
 * marks as not following the schema is never used, also when it happens to be valid JSON.
 */
final class AiCallersTest extends TestCase
{
    /**
     * @return array<string, array{Closure(): array<string, mixed>}>
     */
    public static function callers(): array
    {
        return [
            'supplier document' => [static fn (): array => (new AnthropicOrderDocumentReader)->read('sk-test', AiModels::DEFAULT, 'JVBERi0=')],
            'article PDF' => [static fn (): array => (new AnthropicArticleSpecReader)->read('sk-test', AiModels::DEFAULT, [
                ['key' => 'b1', 'kind' => 'pdf', 'name' => 'a.pdf', 'article' => '', 'media_type' => 'application/pdf', 'base64' => 'JVBERi0='],
            ], [['key' => 'k1', 'name' => 'Spanning', 'type' => 'tekst', 'unit' => '', 'choices' => [], 'multiple' => false]], [['key' => 'a1', 'text' => 'Pomp']])],
            'search engine texts' => [static fn (): array => (new AnthropicSeoSuggester)->suggest('sk-test', AiModels::DEFAULT, [
                'code' => 'A', 'name' => 'Sproeier', 'brand' => null, 'category' => '', 'description' => '', 'specifications' => [], 'keywords' => '', 'wants_text' => false,
            ])],
        ];
    }

    /**
     * @param  Closure(): array<string, mixed>  $call
     */
    #[DataProvider('callers')]
    public function test_effort_is_set_and_an_answer_outside_the_schema_is_not_used(Closure $call): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'schema_enforcement_failed', 'content' => [['type' => 'text', 'text' => '{}']]])]);

        try {
            $call();
            $this->fail('expected a failure');
        } catch (OrderDocumentFailed $error) {
            $this->assertContains($error->errorCode, ['unreadable', 'invalid_output']);
        }
        Http::assertSent(static fn (Request $request): bool => data_get($request->data(), 'output_config.effort') === 'medium');
    }
}
