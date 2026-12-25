<?php

namespace Tests\Feature\Domains\Planner;

use App\Domains\Planner\Recognition\AnthropicPlanRecognizer;
use App\Domains\Planner\Recognition\RecognitionFailed;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The Claude API call of plan recognition against a fake service (ADR 0078): the request carries the own key, the
 * image, the JSON schema and the fallback; answers and errors come back as the planner expects them.
 */
final class AnthropicPlanRecognizerTest extends TestCase
{
    private const string KEY = 'sk-ant-test-0000000000000000';

    private static function message(string $text, string $stopReason = 'end_turn'): PromiseInterface
    {
        return Http::response([
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
            'content' => [['type' => 'text', 'text' => $text]],
            'stop_reason' => $stopReason, 'stop_sequence' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
        ]);
    }

    private static function error(int $status, string $type, string $message): PromiseInterface
    {
        return Http::response(['type' => 'error', 'error' => ['type' => $type, 'message' => $message]], $status);
    }

    /**
     * @param  list<PromiseInterface>  $responses
     */
    private function fake(array $responses): void
    {
        Http::preventStrayRequests();
        Http::fake([AnthropicPlanRecognizer::URL => Http::sequence($responses)]);
    }

    /**
     * @return array{answer: array<mixed>, model: string}
     */
    private function read(): array
    {
        return (new AnthropicPlanRecognizer)->recognize(self::KEY, 'claude-opus-5-5', 'image/png', 'iVBORw0KGgo=', 100, 50);
    }

    private function failure(): RecognitionFailed
    {
        try {
            $this->read();
        } catch (RecognitionFailed $error) {
            return $error;
        }
        $this->fail('Expected RecognitionFailed');
    }

    public function test_sends_the_image_with_schema_and_fallback_and_reads_the_json(): void
    {
        $this->fake([self::message('{"areas":[],"elements":[],"notes":"ok"}')]);

        $result = $this->read();

        $this->assertSame(['areas' => [], 'elements' => [], 'notes' => 'ok'], $result['answer']);
        $this->assertSame('claude-opus-5-5', $result['model']);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('x-api-key', self::KEY)
            && $request->hasHeader('anthropic-beta', 'server-side-fallback-2026-07-01')
            && data_get($request->data(), 'fallbacks') === 'default'
            && data_get($request->data(), 'output_config.format.type') === 'json_schema'
            && data_get($request->data(), 'messages.0.content.0.source.media_type') === 'image/png');
    }

    public function test_retries_once_without_fallback_when_the_beta_is_refused(): void
    {
        $this->fake([self::error(400, 'invalid_request_error', 'fallbacks: unknown field'), self::message('{"areas":[]}')]);

        $this->assertSame(['areas' => []], $this->read()['answer']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => ! array_key_exists('fallbacks', $request->data()) && ! $request->hasHeader('anthropic-beta'));
    }

    public function test_refusal_cut_off_and_unreadable_answers_become_readable_errors(): void
    {
        $this->fake([self::message('', 'refusal'), self::message('{"ar', 'max_tokens'), self::message('geen json')]);

        $this->assertSame('refusal', $this->failure()->errorCode);
        $this->assertSame('too_long', $this->failure()->errorCode);
        $this->assertSame('invalid_output', $this->failure()->errorCode);
    }

    public function test_an_answer_that_never_fitted_the_schema_is_not_used(): void
    {
        // Valid JSON, but the service says it does not follow the schema.
        $this->fake([self::message('{"areas":[]}', 'schema_enforcement_failed')]);

        $this->assertSame('invalid_output', $this->failure()->errorCode);
    }

    public function test_errors_of_the_service_never_show_the_key(): void
    {
        $this->fake([
            self::error(401, 'authentication_error', 'invalid x-api-key'),
            self::error(400, 'invalid_request_error', 'Your credit balance is too low to access the API.'),
            self::error(404, 'not_found_error', 'model: claude-x'),
        ]);

        $auth = $this->failure();
        $this->assertSame('auth', $auth->errorCode);
        $this->assertStringNotContainsString(self::KEY, $auth->getMessage());

        $credit = $this->failure();
        $this->assertSame('no_credit', $credit->errorCode);
        $this->assertSame(402, $credit->status);
        // No second try without fallback when the credit is used up.
        Http::assertSentCount(2);

        $this->assertSame('not_found', $this->failure()->errorCode);
    }

    public function test_a_time_out_is_not_sent_again(): void
    {
        Http::preventStrayRequests();
        $tries = 0;
        Http::fake([AnthropicPlanRecognizer::URL => static function () use (&$tries): never {
            $tries++;
            throw new ConnectionException('cURL error 28: Operation timed out');
        }]);

        $this->assertSame('unreachable', $this->failure()->errorCode);
        $this->assertSame(1, $tries);
    }

    public function test_an_overloaded_service_gets_one_more_try(): void
    {
        $this->fake([self::error(529, 'overloaded_error', 'Overloaded'), self::message('{"areas":[]}')]);

        $this->assertSame(['areas' => []], $this->read()['answer']);
        Http::assertSentCount(2);
    }
}
