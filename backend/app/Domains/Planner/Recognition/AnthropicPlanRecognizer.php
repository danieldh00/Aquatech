<?php

namespace App\Domains\Planner\Recognition;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\NotFoundException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use GuzzleHttp\Client as Guzzle;
use Illuminate\Support\Facades\Log;
use Psr\Http\Client\ClientInterface;

/**
 * Reads a garden plan with the Claude API and the organisation's own key (ADR 0078; never a subscription). One request
 * with the image, structured JSON output and server-side fallback when the model declines; the answer is checked with
 * RecognitionPrompt::validate() by the caller. Errors become a RecognitionFailed with a readable message.
 */
final class AnthropicPlanRecognizer implements PlanRecognizer
{
    /** Beta header of the server-side fallback on a refusal. */
    private const string FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    private readonly ClientInterface $transporter;

    public function __construct(?ClientInterface $transporter = null)
    {
        // Within the 240 s that nginx gives /api/plan/analyze (ADR 0078).
        $this->transporter = $transporter ?? new Guzzle(['timeout' => 230, 'connect_timeout' => 10]);
    }

    public function recognize(string $apiKey, string $model, string $mediaType, string $base64, int $width, int $height): array
    {
        $client = new Client(apiKey: $apiKey, requestOptions: ['transporter' => $this->transporter, 'maxRetries' => 1], openTelemetry: false);
        $request = [
            'model' => $model,
            'maxTokens' => 16000,
            'thinking' => ['type' => 'adaptive'],
            'outputConfig' => ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => RecognitionPrompt::schema()]],
            'system' => RecognitionPrompt::SYSTEM,
            'messages' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $mediaType, 'data' => $base64]],
                    ['type' => 'text', 'text' => "Afbeelding: {$width} × {$height} pixels. Lees dit tuinplan en geef schaal, gebieden en elementen."],
                ],
            ]],
        ];

        try {
            try {
                $message = $client->beta->messages->create(...$request, fallbacks: 'default', betas: [self::FALLBACK_BETA]);
            } catch (BadRequestException $error) {
                if (self::noCredit($error)) {
                    throw $error;
                }
                // Some accounts do not support the fallback beta: once more without it.
                Log::warning('Plan herkennen: verzoek met fallback geweigerd, opnieuw zonder.', ['type' => $error->getType()]);
                $message = $client->beta->messages->create(...$request);
            }
        } catch (APIException $error) {
            throw self::translate($error);
        }

        if ($message->stopReason === 'refusal') {
            throw new RecognitionFailed('refusal', 'De AI-dienst wilde deze afbeelding niet verwerken.');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new RecognitionFailed('too_long', 'Het plan is te complex om in één keer te verwerken. Probeer een uitsnede.');
        }
        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text' && property_exists($block, 'text') && is_string($block->text)) {
                $text .= $block->text;
            }
        }
        $answer = json_decode($text, true);
        if (! is_array($answer)) {
            throw new RecognitionFailed('invalid_output', 'Het antwoord van de AI-dienst was onleesbaar. Probeer het opnieuw.');
        }

        return ['answer' => $answer, 'model' => $message->model];
    }

    /** Whether the error says the credit at Anthropic is used up. */
    private static function noCredit(APIStatusException $error): bool
    {
        return $error instanceof PaymentRequiredException || preg_match('/credit balance/i', (string) $error->getAPIMessage()) === 1;
    }

    /** A readable error for the planner; the API message is shortened and never holds the key. */
    private static function translate(APIException $error): RecognitionFailed
    {
        $detail = $error instanceof APIStatusException ? mb_substr((string) $error->getAPIMessage(), 0, 300) : '';
        Log::warning('Plan herkennen: de AI-dienst gaf een fout.', ['class' => $error::class, 'status' => $error instanceof APIStatusException ? $error->status : null]);

        return match (true) {
            $error instanceof AuthenticationException => new RecognitionFailed('auth', 'De API-sleutel wordt geweigerd. Controleer de API-sleutel bij Beheer > Instellingen > AI.'),
            $error instanceof PermissionDeniedException => new RecognitionFailed('permission', "Deze API-sleutel heeft geen toegang: {$detail}"),
            $error instanceof NotFoundException => new RecognitionFailed('not_found', "Model niet beschikbaar voor deze API-sleutel: {$detail}"),
            $error instanceof RateLimitException => new RecognitionFailed('rate_limited', 'De AI-dienst is even overbelast. Probeer het later opnieuw.', 429),
            $error instanceof APIStatusException && self::noCredit($error) => new RecognitionFailed('no_credit', 'Het API-tegoed bij Anthropic is op. Koop tegoed via console.anthropic.com; daarna werkt automatisch herkennen meteen weer.', 402),
            $error instanceof BadRequestException => new RecognitionFailed('bad_request', "De AI-dienst weigert het verzoek: {$detail}"),
            $error instanceof APIConnectionException => new RecognitionFailed('unreachable', 'De AI-dienst is niet bereikbaar. Probeer het later opnieuw.'),
            default => new RecognitionFailed('api_error', 'Fout bij de AI-dienst. Probeer het later opnieuw.'),
        };
    }
}
