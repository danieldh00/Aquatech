<?php

namespace App\Domains\Purchasing\Documents;

use App\Domains\Settings\AiUsageRecorder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Reads a supplier PDF with the Claude API and the organisation's own key (never a subscription): one request with the
 * PDF as document block and a structured JSON answer. Through Laravel's HTTP client like the other outside services.
 */
final class AnthropicOrderDocumentReader implements OrderDocumentReader
{
    private const string URL = 'https://api.anthropic.com/v1/messages';

    private const string VERSION = '2026-10-21';

    private const int TIMEOUT_SECONDS = 120;

    private const string SYSTEM = 'Je leest een document van een leverancier (orderbevestiging, proforma, pakbon of factuur) voor een beregeningsbedrijf. '
        .'Geef alleen wat er letterlijk staat, verzin niets. Bedragen in euro excl. btw als getal. Een regel zonder aantal of prijs laat je leeg (null). '
        .'unit_price is de brutoprijs per eenheid vóór korting; discount_pct is de korting in procenten, apart. Zet nooit de nettoprijs na korting in unit_price. '
        .'Transport-, vracht- of verzendkosten staan in freight_amount, niet als regel. Het soort document: orderbevestiging, proforma, pakbon, factuur of overig.';

    /**
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        $number = ['type' => ['number', 'null']];
        $text = ['type' => ['string', 'null']];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['kind', 'supplier_name', 'document_number', 'document_date', 'lines', 'freight_amount'],
            'properties' => [
                'kind' => ['type' => 'string'],
                'supplier_name' => $text,
                'document_number' => $text,
                'document_date' => $text,
                'freight_amount' => $number,
                'lines' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['supplier_sku', 'ean', 'description', 'quantity', 'unit', 'unit_price', 'discount_pct'],
                    'properties' => ['supplier_sku' => $text, 'ean' => $text, 'description' => $text, 'quantity' => $number, 'unit' => $text, 'unit_price' => $number, 'discount_pct' => $number],
                ]],
            ],
        ];
    }

    public function read(string $apiKey, string $model, string $pdfBase64): array
    {
        $body = [
            'model' => $model,
            'max_tokens' => 16000,
            'output_config' => ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => self::schema()]],
            'system' => self::SYSTEM,
            'messages' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $pdfBase64]],
                    ['type' => 'text', 'text' => 'Lees dit document: leverancier, documentnummer en -datum (JJJJ-MM-DD), alle regels en de vrachtkosten.'],
                ],
            ]],
        ];
        try {
            $response = Http::withHeaders(['x-api-key' => $apiKey, 'anthropic-version' => self::VERSION])->acceptJson()->asJson()
                ->timeout(self::TIMEOUT_SECONDS)->connectTimeout(10)->withoutRedirecting()->post(self::URL, $body);
        } catch (ConnectionException) {
            throw new OrderDocumentFailed('unreachable', 'De AI-dienst is niet bereikbaar. Probeer het later opnieuw.');
        }
        if (! $response->successful()) {
            $status = $response->status();
            Log::warning('Document inlezen: de AI-dienst gaf een fout.', ['status' => $status]);

            throw match (true) {
                $status === 401 => new OrderDocumentFailed('auth', 'De API-sleutel wordt geweigerd. Controleer de API-sleutel bij Beheer > Koppelingen > AI-sleutel.'),
                $status === 402 => new OrderDocumentFailed('no_credit', 'Het API-tegoed bij Anthropic is op.', 402),
                $status === 429 => new OrderDocumentFailed('rate_limited', 'De AI-dienst is even overbelast. Probeer het later opnieuw.', 429),
                default => new OrderDocumentFailed('api_error', 'Fout bij de AI-dienst. Probeer het later opnieuw.'),
            };
        }
        if (in_array($response->json('stop_reason'), ['refusal', 'max_tokens', 'schema_enforcement_failed'], true)) {
            throw new OrderDocumentFailed('unreadable', 'Dit document kon niet worden gelezen. Vul de regels met de hand in.');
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
            throw new OrderDocumentFailed('invalid_output', 'Het antwoord van de AI-dienst was onleesbaar. Probeer het opnieuw.');
        }
        $used = $response->json('model');

        return ['answer' => $answer, 'model' => is_string($used) && $used !== '' ? $used : $model, 'usage' => AiUsageRecorder::tokensOf($response->json('usage'))];
    }
}
