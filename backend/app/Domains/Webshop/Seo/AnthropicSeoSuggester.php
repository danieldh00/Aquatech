<?php

namespace App\Domains\Webshop\Seo;

use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Settings\AiUsageRecorder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Asks the Claude API (the organisation's own key, never a subscription) for search keywords and the texts for search
 * engines of one article (title, description, brand and a draft product text when that is missing): one request with the known facts and a structured JSON answer. No web search.
 */
final class AnthropicSeoSuggester implements SeoSuggester
{
    private const string URL = 'https://api.anthropic.com/v1/messages';

    private const string VERSION = '2026-10-21';

    private const int TIMEOUT_SECONDS = 60;

    private const string SYSTEM = 'Je helpt een webshop voor beregening en tuinwatersystemen (Nederland) bij het vindbaar maken van een artikel. '
        .'Geef zoekwoorden: synoniemen, gangbare Nederlandse en Vlaamse vaknamen, merknamen en veelgemaakte spelfouten die een klant in de zoekbalk kan typen. '
        .'Geen woorden die al in de naam staan, geen marketingtaal, geen verzonnen eigenschappen. '
        .'De omschrijving voor zoekmachines is een gewone zin of twee in het Nederlands van hoogstens 160 tekens, zonder lijst met zoekwoorden, op basis van de gegeven feiten. '
        .'De titel is hoogstens 60 tekens: wat het is, met het merk of de maat als die bekend zijn, zonder de naam van de webshop. '
        .'Het merk alleen als het letterlijk in de gegevens staat, anders leeg. '
        .'De producttekst alleen als erom wordt gevraagd, anders leeg: 60 tot 120 woorden in gewone alinea\'s, zonder opmaak, over wat het is en waar je het voor gebruikt. '
        .'Gebruik alleen de gegeven feiten: verzin nooit maten, eigenschappen, keurmerken, garantie, levertijd of prijs. Zijn er te weinig feiten voor een veld, laat dat veld dan leeg.';

    /**
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['keywords', 'title', 'description', 'brand', 'product_text'],
            'properties' => [
                'keywords' => ['type' => 'array', 'items' => ['type' => 'string']],
                'title' => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'brand' => ['type' => 'string'],
                'product_text' => ['type' => 'string'],
            ],
        ];
    }

    public function suggest(string $apiKey, string $model, array $facts): array
    {
        $lines = ['Artikelcode: '.$facts['code'], 'Naam: '.$facts['name']];
        if ($facts['brand'] !== null && $facts['brand'] !== '') {
            $lines[] = 'Merk: '.$facts['brand'];
        }
        if ($facts['category'] !== '') {
            $lines[] = 'Categorie: '.$facts['category'];
        }
        if ($facts['description'] !== '') {
            $lines[] = 'Omschrijving: '.$facts['description'];
        }
        if ($facts['specifications'] !== []) {
            $lines[] = 'Kenmerken: '.implode('; ', $facts['specifications']);
        }
        if ($facts['keywords'] !== '') {
            $lines[] = 'Zoekwoorden die er al zijn (niet herhalen): '.$facts['keywords'];
        }
        $lines[] = $facts['wants_text'] ? 'Producttekst: graag een voorstel, die ontbreekt of is te kort.' : 'Producttekst: niet nodig, laat leeg.';
        $body = [
            'model' => $model,
            'max_tokens' => 6000,
            'output_config' => ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => self::schema()]],
            'system' => self::SYSTEM,
            'messages' => [['role' => 'user', 'content' => implode("\n", $lines)]],
        ];
        try {
            $response = Http::withHeaders(['x-api-key' => $apiKey, 'anthropic-version' => self::VERSION])->acceptJson()->asJson()
                ->timeout(self::TIMEOUT_SECONDS)->connectTimeout(10)->withoutRedirecting()->post(self::URL, $body);
        } catch (ConnectionException) {
            throw new OrderDocumentFailed('unreachable', 'De AI-dienst is niet bereikbaar. Probeer het later opnieuw.');
        }
        if (! $response->successful()) {
            $status = $response->status();
            Log::warning('Zoekwoorden voorstellen: de AI-dienst gaf een fout.', ['status' => $status]);

            throw match (true) {
                $status === 401 => new OrderDocumentFailed('auth', 'De API-sleutel wordt geweigerd. Controleer de API-sleutel bij Beheer > Koppelingen > AI-sleutel.'),
                $status === 402 => new OrderDocumentFailed('no_credit', 'Het API-tegoed bij Anthropic is op.', 402),
                $status === 429 => new OrderDocumentFailed('rate_limited', 'De AI-dienst is even overbelast. Probeer het later opnieuw.', 429),
                default => new OrderDocumentFailed('api_error', 'Fout bij de AI-dienst. Probeer het later opnieuw.'),
            };
        }
        if (in_array($response->json('stop_reason'), ['refusal', 'max_tokens', 'schema_enforcement_failed'], true)) {
            throw new OrderDocumentFailed('invalid_output', 'De AI-dienst gaf geen bruikbaar voorstel. Probeer het opnieuw.');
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
