<?php

namespace Tests\Feature\Domains\Planner;

use App\Domains\Planner\Recognition\AnthropicPlanRecognizer;
use App\Domains\Planner\Recognition\RecognitionFailed;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

/**
 * The Claude API call of plan recognition against a fake transport (ADR 0078): the request carries the own key, the
 * image, the JSON schema and the fallback; answers and errors come back as the planner expects them.
 */
final class AnthropicPlanRecognizerTest extends TestCase
{
    private const string KEY = 'sk-ant-test-0000000000000000';

    /** @var list<RequestInterface> */
    private array $sent = [];

    /**
     * @param  list<Response>  $responses
     */
    private function recognizer(array $responses): AnthropicPlanRecognizer
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::mapRequest(function (RequestInterface $request): RequestInterface {
            $this->sent[] = $request;

            return $request;
        }));

        return new AnthropicPlanRecognizer(new Client(['handler' => $stack]));
    }

    private static function message(string $text, string $stopReason = 'end_turn'): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
            'content' => [['type' => 'text', 'text' => $text]],
            'stop_reason' => $stopReason, 'stop_sequence' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
        ]));
    }

    private static function error(int $status, string $type, string $message): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], (string) json_encode(['type' => 'error', 'error' => ['type' => $type, 'message' => $message]]));
    }

    private function failure(AnthropicPlanRecognizer $recognizer): RecognitionFailed
    {
        try {
            $recognizer->recognize(self::KEY, 'claude-opus-5-5', 'image/png', 'iVBORw0KGgo=', 100, 50);
        } catch (RecognitionFailed $error) {
            return $error;
        }
        $this->fail('Expected RecognitionFailed');
    }

    public function test_sends_the_image_with_schema_and_fallback_and_reads_the_json(): void
    {
        $result = $this->recognizer([self::message('{"areas":[],"elements":[],"notes":"ok"}')])
            ->recognize(self::KEY, 'claude-opus-5-5', 'image/png', 'iVBORw0KGgo=', 100, 50);

        $this->assertSame(['areas' => [], 'elements' => [], 'notes' => 'ok'], $result['answer']);
        $this->assertSame('claude-opus-5-5', $result['model']);
        $request = $this->sent[0];
        $this->assertSame('Bearer '.self::KEY, $request->getHeaderLine('Authorization'));
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $request->getHeaderLine('anthropic-beta'));
        $body = json_decode((string) $request->getBody(), true);
        $this->assertIsArray($body);
        $this->assertSame('default', $body['fallbacks']);
        $this->assertSame('json_schema', data_get($body, 'output_config.format.type'));
        $this->assertSame('image/png', data_get($body, 'messages.0.content.0.source.media_type'));
    }

    public function test_retries_once_without_fallback_when_the_beta_is_refused(): void
    {
        $result = $this->recognizer([
            self::error(400, 'invalid_request_error', 'fallbacks: unknown field'),
            self::message('{"areas":[]}'),
        ])->recognize(self::KEY, 'claude-opus-5-5', 'image/png', 'iVBORw0KGgo=', 100, 50);

        $this->assertSame(['areas' => []], $result['answer']);
        $this->assertCount(2, $this->sent);
        $second = json_decode((string) $this->sent[1]->getBody(), true);
        $this->assertIsArray($second);
        $this->assertArrayNotHasKey('fallbacks', $second);
    }

    public function test_refusal_cut_off_and_unreadable_answers_become_readable_errors(): void
    {
        $this->assertSame('refusal', $this->failure($this->recognizer([self::message('', 'refusal')]))->errorCode);
        $this->assertSame('too_long', $this->failure($this->recognizer([self::message('{"ar', 'max_tokens')]))->errorCode);
        $this->assertSame('invalid_output', $this->failure($this->recognizer([self::message('geen json')]))->errorCode);
    }

    public function test_errors_of_the_service_never_show_the_key(): void
    {
        $auth = $this->failure($this->recognizer([self::error(401, 'authentication_error', 'invalid x-api-key')]));
        $this->assertSame('auth', $auth->errorCode);
        $this->assertStringNotContainsString(self::KEY, $auth->getMessage());

        $this->sent = [];
        $credit = $this->failure($this->recognizer([self::error(400, 'invalid_request_error', 'Your credit balance is too low to access the API.')]));
        $this->assertSame('no_credit', $credit->errorCode);
        $this->assertSame(402, $credit->status);
        // No second try without fallback when the credit is used up.
        $this->assertCount(1, $this->sent);

        $model = $this->failure($this->recognizer([self::error(404, 'not_found_error', 'model: claude-x')]));
        $this->assertSame('not_found', $model->errorCode);
    }
}
