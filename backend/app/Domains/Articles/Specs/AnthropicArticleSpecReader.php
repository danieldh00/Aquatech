<?php

namespace App\Domains\Articles\Specs;

use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Settings\AiUsageRecorder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Reads specifications from article PDFs with the Claude API and the organisation's own key (never a subscription):
 * one request with the PDFs as document blocks and a structured JSON answer.
 */
final class AnthropicArticleSpecReader implements ArticleSpecReader
{
    private const string URL = 'https://api.anthropic.com/v1/messages';

    private const string VERSION = '2026-10-21';

    private const int TIMEOUT_SECONDS = 120;

    private const string SYSTEM = 'Je leest technische documentatie (datasheet, handleiding) van een artikel voor een beregeningsbedrijf. '
        .'Geef alleen technische kenmerken die er letterlijk staan (bijvoorbeeld werkdruk, debiet, aansluiting, materiaal, afmeting). '
        .'Geen marketingtekst en niets afleiden of omrekenen. Per kenmerk: de naam, de waarde met eenheid, de bestandsnaam waaruit het komt '
        .'en de zin uit het document waarin het staat (quote, letterlijk overgenomen).';

    /**
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        $text = ['type' => 'string'];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['specifications'],
            'properties' => ['specifications' => ['type' => 'array', 'items' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['name', 'value', 'source', 'quote'],
                'properties' => ['name' => $text, 'value' => $text, 'source' => $text, 'quote' => $text],
            ]]],
        ];
    }

    public function read(string $apiKey, string $model, array $files): array
    {
        $content = [];
        foreach ($files as $file) {
            $content[] = ['type' => 'text', 'text' => 'Bestand: '.$file['name']];
            $content[] = ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $file['base64']]];
        }
        $content[] = ['type' => 'text', 'text' => 'Geef de technische kenmerken van dit artikel uit bovenstaande bestanden.'];
        $body = [
            'model' => $model,
            'max_tokens' => 10000,
            'output_config' => ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => self::schema()]],
            'system' => self::SYSTEM,
            'messages' => [['role' => 'user', 'content' => $content]],
        ];
        try {
            $response = Http::withHeaders(['x-api-key' => $apiKey, 'anthropic-version' => self::VERSION])->acceptJson()->asJson()
                ->timeout(self::TIMEOUT_SECONDS)->connectTimeout(10)->withoutRedirecting()->post(self::URL, $body);
        } catch (ConnectionException) {
            throw new OrderDocumentFailed('unreachable', 'De AI-dienst is niet bereikbaar. Probeer het later opnieuw.');
        }
        if (! $response->successful()) {
            $status = $response->status();
            Log::warning('Specificaties lezen: de AI-dienst gaf een fout.', ['status' => $status]);

            throw match (true) {
                $status === 401 => new OrderDocumentFailed('auth', 'De API-sleutel wordt geweigerd. Controleer de API-sleutel bij Beheer > Koppelingen > AI-sleutel.'),
                $status === 402 => new OrderDocumentFailed('no_credit', 'Het API-tegoed bij Anthropic is op.', 402),
                $status === 429 => new OrderDocumentFailed('rate_limited', 'De AI-dienst is even overbelast. Probeer het later opnieuw.', 429),
                default => new OrderDocumentFailed('api_error', 'Fout bij de AI-dienst. Probeer het later opnieuw.'),
            };
        }
        if (in_array($response->json('stop_reason'), ['refusal', 'max_tokens', 'schema_enforcement_failed'], true)) {
            throw new OrderDocumentFailed('unreadable', 'Deze PDF kon niet worden gelezen.');
        }
        $text = '';
        $blocks = $response->json('content');
        foreach (is_array($blocks) ? $blocks : [] as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                $text .= $block['text'];
            }
        }
        $answer = json_decode($text, true);
        if (! is_array($answer)) {
            throw new OrderDocumentFailed('invalid_output', 'Het antwoord van de AI-dienst was onleesbaar. Probeer het opnieuw.');
        }
        $used = $response->json('model');

        return ['answer' => $answer, 'model' => is_string($used) && $used !== '' ? $used : $model, 'usage' => AiUsageRecorder::tokensOf($response->json('usage'))];
    }
}
