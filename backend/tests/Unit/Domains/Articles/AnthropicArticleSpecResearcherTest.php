<?php

namespace Tests\Unit\Domains\Articles;

use App\Domains\Articles\Specs\AnthropicArticleSpecResearcher;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The web search lookup: the JSON answer, the pages the search returned and the readable failures.
 */
final class AnthropicArticleSpecResearcherTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $body
     * @return array{answer: array<mixed>, urls: list<string>, model: string}
     */
    private function lookup(array $body, int $status = 200): array
    {
        Http::swap(new Factory);
        Http::fake(['api.anthropic.com/*' => Http::response($body, $status)]);

        return (new AnthropicArticleSpecResearcher)->research('sk-test', 'claude-sonnet-5-5', [['label' => 'Naam', 'value' => 'Sproeier']]);
    }

    public function test_the_answer_and_the_returned_pages_are_collected(): void
    {
        $result = $this->lookup(['model' => 'claude-sonnet-5-5', 'usage' => ['input_tokens' => 10, 'output_tokens' => 5], 'content' => [
            ['type' => 'web_search_tool_result', 'content' => [['url' => 'https://a.example/1'], ['url' => 'https://a.example/1']]],
            ['type' => 'text', 'text' => 'Hier: {"specifications": [{"name": "Druk", "value": "6 bar", "source": "https://a.example/1", "quote": "6 bar"}]} klaar', 'citations' => [['url' => 'https://b.example/2']]],
        ]]);

        $this->assertSame(['https://a.example/1', 'https://b.example/2'], $result['urls']);
        $this->assertStringContainsString('Druk', (string) json_encode($result['answer']));
        $this->assertSame('claude-sonnet-5-5', $result['model']);
    }

    public function test_an_unreadable_answer_or_refusal_is_a_readable_error(): void
    {
        foreach ([
            [['content' => [['type' => 'text', 'text' => 'geen json']]], 'invalid_output'],
            [['stop_reason' => 'refusal', 'content' => []], 'unreadable'],
        ] as [$body, $code]) {
            try {
                $this->lookup($body);
                $this->fail('expected a failure');
            } catch (OrderDocumentFailed $error) {
                $this->assertSame($code, $error->errorCode);
            }
        }
    }

    public function test_http_errors_map_to_codes(): void
    {
        foreach ([401 => 'auth', 402 => 'no_credit', 429 => 'rate_limited', 500 => 'api_error'] as $status => $code) {
            try {
                $this->lookup(['error' => 'x'], $status);
                $this->fail('expected a failure');
            } catch (OrderDocumentFailed $error) {
                $this->assertSame($code, $error->errorCode);
            }
        }
    }

    public function test_an_unreachable_service_is_reported(): void
    {
        Http::fake(fn () => throw new ConnectionException('weg'));
        $this->expectException(OrderDocumentFailed::class);
        (new AnthropicArticleSpecResearcher)->research('sk-test', 'claude-sonnet-5-5', []);
    }
}
