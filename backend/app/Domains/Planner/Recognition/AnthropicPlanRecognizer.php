<?php

namespace App\Domains\Planner\Recognition;

use App\Domains\Settings\AiUsageRecorder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Reads a garden plan with the Claude API and the organisation's own key (ADR 0078; never a subscription). One request
 * to the Messages API with the image, structured JSON output and server-side fallback when the model declines; the
 * answer is checked with RecognitionPrompt::validate() by the caller. Through Laravel's HTTP client like the other
 * outside services (no extra package). Errors become a RecognitionFailed with a readable message.
 */
final class AnthropicPlanRecognizer implements PlanRecognizer
{
    public const string URL = 'https://api.anthropic.com/v1/messages';

    /** API version the request is written for. */
    private const string VERSION = '2026-10-21';

    /** Beta header of the server-side fallback on a refusal. */
    private const string FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    /** Within the 240 s that nginx gives /api/plan/analyze (ADR 0078). */
    private const int TIMEOUT_SECONDS = 230;

    /**
     * Statuses worth one more try: overloaded or a passing server error. A lost connection or a time-out is never
     * tried again: the service may still be reading (and billing) the first request, and nginx stops at 240 s.
     */
    private const array RETRY_STATUSES = [500, 502, 503, 504, 529];

    public function recognize(string $apiKey, string $model, string $mediaType, string $base64, int $width, int $height): array
    {
        $body = [
            'model' => $model,
            'max_tokens' => 16000,
            'thinking' => ['type' => 'adaptive'],
            'output_config' => ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => RecognitionPrompt::schema()]],
            'system' => RecognitionPrompt::SYSTEM,
            'messages' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mediaType, 'data' => $base64]],
                    ['type' => 'text', 'text' => "Afbeelding: {$width} × {$height} pixels. Lees dit tuinplan en geef schaal, gebieden en elementen."],
                ],
            ]],
        ];

        $response = $this->send($apiKey, [...$body, 'fallbacks' => 'default'], [self::FALLBACK_BETA]);
        if ($response->status() === 400 && ! self::noCredit($response)) {
            // Some accounts do not support the fallback beta: once more without it.
            Log::warning('Plan herkennen: verzoek met fallback geweigerd, opnieuw zonder.', ['type' => self::errorType($response)]);
            $response = $this->send($apiKey, $body, []);
        }
        if (! $response->successful()) {
            throw self::translate($response);
        }

        $stopReason = $response->json('stop_reason');
        if ($stopReason === 'refusal') {
            throw new RecognitionFailed('refusal', 'De AI-dienst wilde deze afbeelding niet verwerken.');
        }
        if ($stopReason === 'max_tokens') {
            throw new RecognitionFailed('too_long', 'Het plan is te complex om in één keer te verwerken. Probeer een uitsnede.');
        }
        if ($stopReason === 'schema_enforcement_failed') {
            // The answer never fitted the schema and may be cut short: nothing of it is used.
            throw new RecognitionFailed('invalid_output', 'Het antwoord van de AI-dienst was onleesbaar. Probeer het opnieuw.');
        }
        $text = '';
        $content = $response->json('content');
        foreach (is_array($content) ? $content : [] as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                $text .= $block['text'];
            }
        }
        $answer = json_decode($text, true);
        if (! is_array($answer)) {
            throw new RecognitionFailed('invalid_output', 'Het antwoord van de AI-dienst was onleesbaar. Probeer het opnieuw.');
        }
        $used = $response->json('model');

        return ['answer' => $answer, 'model' => is_string($used) && $used !== '' ? $used : $model, 'usage' => AiUsageRecorder::tokensOf($response->json('usage'))];
    }

    /**
     * Sends one request; an overloaded service or a lost connection gets one more try.
     *
     * @param  array<string, mixed>  $body
     * @param  list<string>  $betas
     */
    private function send(string $apiKey, array $body, array $betas): Response
    {
        $headers = ['x-api-key' => $apiKey, 'anthropic-version' => self::VERSION];
        if ($betas !== []) {
            $headers['anthropic-beta'] = implode(',', $betas);
        }

        try {
            return $this->client($headers)->post(self::URL, $body);
        } catch (ConnectionException) {
            Log::warning('Plan herkennen: de AI-dienst is niet bereikbaar.');
            throw new RecognitionFailed('unreachable', 'De AI-dienst is niet bereikbaar. Probeer het later opnieuw.');
        }
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function client(array $headers): PendingRequest
    {
        return Http::withHeaders($headers)->acceptJson()->asJson()
            ->timeout(self::TIMEOUT_SECONDS)->connectTimeout(10)->withoutRedirecting()
            ->retry(2, 1000, static fn (\Throwable $error): bool => $error instanceof RequestException
                && in_array($error->response->status(), self::RETRY_STATUSES, true), throw: false);
    }

    /** Whether the answer says the credit at Anthropic is used up. */
    private static function noCredit(Response $response): bool
    {
        return $response->status() === 402 || preg_match('/credit balance/i', self::errorMessage($response)) === 1;
    }

    private static function errorType(Response $response): string
    {
        $type = $response->json('error.type');

        return is_string($type) ? $type : '';
    }

    /** The error message of the API, shortened; it never holds the key. */
    private static function errorMessage(Response $response): string
    {
        $message = $response->json('error.message');

        return is_string($message) ? mb_substr($message, 0, 300) : '';
    }

    /** A readable error for the planner. */
    private static function translate(Response $response): RecognitionFailed
    {
        $status = $response->status();
        $detail = self::errorMessage($response);
        Log::warning('Plan herkennen: de AI-dienst gaf een fout.', ['status' => $status, 'type' => self::errorType($response)]);

        return match (true) {
            $status === 401 => new RecognitionFailed('auth', 'De API-sleutel wordt geweigerd. Controleer de API-sleutel bij Beheer > Koppelingen > AI-sleutel.'),
            self::noCredit($response) => new RecognitionFailed('no_credit', 'Het API-tegoed bij Anthropic is op. Koop tegoed via console.anthropic.com; daarna werkt automatisch herkennen meteen weer.', 402),
            $status === 403 => new RecognitionFailed('permission', "Deze API-sleutel heeft geen toegang: {$detail}"),
            $status === 404 => new RecognitionFailed('not_found', "Model niet beschikbaar voor deze API-sleutel: {$detail}"),
            $status === 429 => new RecognitionFailed('rate_limited', 'De AI-dienst is even overbelast. Probeer het later opnieuw.', 429),
            $status === 400 => new RecognitionFailed('bad_request', "De AI-dienst weigert het verzoek: {$detail}"),
            default => new RecognitionFailed('api_error', 'Fout bij de AI-dienst. Probeer het later opnieuw.'),
        };
    }
}
