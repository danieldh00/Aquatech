<?php

namespace App\Domains\Website\Seo;

use App\Domains\Planner\Recognition\AiDailyQuota;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\AiUsageRecorder;
use App\Domains\Settings\Settings;
use App\Domains\Website\Settings\WebsiteSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Asks the Claude API for the website, with the key, the model and the daily limit of the Hub (Beheer > Koppelingen > AI-sleutel). Without a
 * key there it uses the one that came along from the old website, so nobody has to move it by hand.
 */
final readonly class WebsiteAi
{
    private const string URL = 'https://api.anthropic.com/v1/messages';

    private const string VERSION = '2026-10-21';

    /** In seconds, below the minute that nginx waits. */
    private const int TIMEOUT = 50;

    public function __construct(private Settings $hub, private WebsiteSettings $website, private AiDailyQuota $quota, private AiUsageRecorder $usage) {}

    public function isReady(): bool
    {
        return $this->hub->bool('aiEnabled') && $this->key() !== '';
    }

    public function model(): string
    {
        $model = $this->hub->string('aiModel');

        return array_key_exists($model, AiModels::SELECTABLE) ? $model : AiModels::DEFAULT;
    }

    /**
     * @param  list<array<string, mixed>>  $content  Content blocks of the question
     * @param  array<string, mixed>  $schema  JSON schema of the answer
     * @return array<mixed>
     *
     * @throws AiFailed
     */
    public function ask(string $system, array $content, array $schema): array
    {
        if (! $this->isReady()) {
            throw new AiFailed('AI staat uit of heeft nog geen API-sleutel (Beheer > Koppelingen > AI-sleutel).');
        }
        if (! $this->quota->take()) {
            throw new AiFailed('Het dagelijkse maximum voor AI-verzoeken is bereikt. Probeer het morgen opnieuw.');
        }
        try {
            $response = Http::withHeaders(['x-api-key' => $this->key(), 'anthropic-version' => self::VERSION])->acceptJson()->asJson()
                ->connectTimeout(5)->timeout(self::TIMEOUT)->withoutRedirecting()->post(self::URL, [
                    'model' => $this->model(),
                    'max_tokens' => 8000,
                    'output_config' => ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => $schema]],
                    'system' => $system,
                    'messages' => [['role' => 'user', 'content' => $content]],
                ]);
        } catch (ConnectionException) {
            $this->quota->release();
            throw new AiFailed('De AI-dienst gaf op tijd geen antwoord. Probeer het later opnieuw.');
        }
        if (! $response->successful()) {
            $this->quota->release();
            throw self::refused($response);
        }
        $used = $response->json('model');
        $this->usage->record('website_voorstel', is_string($used) && $used !== '' ? $used : $this->model(), AiUsageRecorder::tokensOf($response->json('usage')), Auth::id() === null ? null : (string) Auth::id());

        $text = '';
        $blocks = $response->json('content');
        foreach (is_array($blocks) ? $blocks : [] as $block) {
            // The other blocks are about the thinking of the model.
            if (is_array($block) && ($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                $text .= $block['text'];
            }
        }
        $answer = json_decode($text, true);
        if ($response->json('stop_reason') !== 'end_turn' || ! is_array($answer)) {
            throw new AiFailed('De AI gaf geen bruikbaar voorstel. Probeer het opnieuw.');
        }

        return $answer;
    }

    private function key(): string
    {
        $key = $this->hub->string('anthropicApiKey');

        return $key === '' ? $this->website->get(WebsiteSettings::AI_KEY) : $key;
    }

    private static function refused(Response $response): AiFailed
    {
        $status = $response->status();
        // The type only: the message can hold a part of the content.
        Log::warning('Voorstel voor de website: de AI-dienst gaf een fout.', ['status' => $status, 'type' => $response->json('error.type')]);

        return new AiFailed(match ($status) {
            401, 403 => 'De API-sleutel wordt geweigerd. Controleer hem bij Beheer > Koppelingen > AI-sleutel.',
            402 => 'Het API-tegoed bij Anthropic is op.',
            404 => 'Het gekozen model is met deze sleutel niet beschikbaar. Kies een ander model bij Beheer > Koppelingen > AI-sleutel.',
            429 => 'De AI-dienst is even overbelast. Probeer het over een paar minuten opnieuw.',
            default => "De AI-dienst gaf een fout ({$status}). Probeer het later opnieuw.",
        });
    }
}
