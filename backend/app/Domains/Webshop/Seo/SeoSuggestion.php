<?php

namespace App\Domains\Webshop\Seo;

use App\Domains\Articles\Article;
use App\Domains\Planner\Recognition\AiDailyQuota;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\AiUsageRecorder;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\KeywordLists;
use App\Domains\Webshop\ShopArticleTerms;

/**
 * A concept of search keywords and a description for search engines for one article (TAK-0039). Checks that AI is on and set
 * up, takes one request from the daily AI ceiling (given back when the service itself failed) and cleans the answer: the
 * keywords are added to the existing ones (no doubles, at most 500 characters), the description is one tidy line of at most
 * 160 characters. Nothing is saved: the admin sees the concept in the article form and chooses.
 */
final class SeoSuggestion
{
    public const int MAX_DESCRIPTION = 160;

    public function __construct(private readonly Settings $settings, private readonly AiDailyQuota $quota, private readonly SeoSuggester $suggester, private readonly AiUsageRecorder $usage) {}

    /**
     * @return array{keywords: string, added: list<string>, seo_description: string, model: string}
     *
     * @throws OrderDocumentFailed when AI is off or not set up, the ceiling is reached or the service failed
     */
    public function suggest(Article $article): array
    {
        if (! $this->settings->bool('aiEnabled')) {
            throw new OrderDocumentFailed('disabled', 'Voorstellen met AI staat uit (Beheer > Koppelingen > AI-sleutel).', 409);
        }
        $apiKey = $this->settings->string('anthropicApiKey');
        if ($apiKey === '') {
            throw new OrderDocumentFailed('not_configured', 'AI is niet ingesteld: een beheerder kan de API-sleutel invullen bij Beheer > Koppelingen > AI-sleutel.', 409);
        }
        $model = $this->settings->string('aiModel');
        $model = array_key_exists($model, AiModels::SELECTABLE) ? $model : AiModels::DEFAULT;
        $terms = ShopArticleTerms::query()->where('article_id', $article->id)->first(['brand', 'keywords']);
        $existing = trim((string) $terms?->keywords);
        $specifications = [];
        foreach (array_slice($article->specifications, 0, 20) as $specification) {
            $specifications[] = mb_substr($specification['name'].': '.$specification['value'], 0, 120);
        }
        $facts = [
            'code' => $article->code, 'name' => $article->name, 'brand' => $terms?->brand,
            'description' => mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $article->description))), 0, 1500),
            'specifications' => $specifications, 'keywords' => $existing,
        ];
        if (! $this->quota->take()) {
            throw new OrderDocumentFailed('daily_limit', 'Het dagelijkse maximum voor AI-verzoeken is bereikt. Probeer het morgen opnieuw.', 429);
        }
        try {
            $made = $this->suggester->suggest($apiKey, $model, $facts);
        } catch (OrderDocumentFailed $error) {
            if (in_array($error->errorCode, ['auth', 'no_credit', 'rate_limited', 'api_error', 'unreachable'], true)) {
                $this->quota->release();
            }
            throw $error;
        }
        $this->usage->record('zoekwoorden_voorstel', $made['model'], $made['usage'] ?? [], auth()->id() === null ? null : (string) auth()->id());

        return [...self::clean($made['answer'], $existing, $article->name), 'model' => $made['model']];
    }

    /**
     * The proposal as the form takes it: new keywords only (not in the name or the existing list), merged after the existing ones;
     * the description cut at a whole word to MAX_DESCRIPTION characters.
     *
     * @param  array<mixed>  $answer
     * @return array{keywords: string, added: list<string>, seo_description: string}
     */
    public static function clean(array $answer, string $existing, string $name): array
    {
        $known = [];
        foreach (explode(',', $existing) as $word) {
            $known[mb_strtolower(trim($word))] = true;
        }
        $known[mb_strtolower($name)] = true;
        $proposed = [];
        foreach (is_array($answer['keywords'] ?? null) ? array_slice($answer['keywords'], 0, 40) : [] as $word) {
            $word = is_string($word) ? trim((string) preg_replace('/\s+/u', ' ', str_replace(',', ' ', $word))) : '';
            $lower = mb_strtolower($word);
            if ($word !== '' && mb_strlen($word) <= 40 && ! isset($known[$lower])) {
                $proposed[$lower] = $word;
            }
        }
        $merged = KeywordLists::merge($existing === '' ? null : $existing, implode(', ', $proposed));
        // Only what fits in the 500 characters counts as added.
        $inMerged = [];
        foreach (explode(',', $merged) as $word) {
            $inMerged[mb_strtolower(trim($word))] = true;
        }
        $kept = array_values(array_filter($proposed, static fn (string $word): bool => isset($inMerged[mb_strtolower($word)])));
        $description = trim((string) preg_replace('/\s+/u', ' ', is_string($answer['description'] ?? null) ? $answer['description'] : ''));
        if (mb_strlen($description) > self::MAX_DESCRIPTION) {
            $cut = mb_substr($description, 0, self::MAX_DESCRIPTION);
            $space = mb_strrpos($cut, ' ');
            $description = rtrim($space === false ? $cut : mb_substr($cut, 0, $space), ' ,;:-');
        }

        return ['keywords' => $merged, 'added' => $kept, 'seo_description' => $description];
    }
}
