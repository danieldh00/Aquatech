<?php

namespace App\Domains\Webshop\Seo;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleDirectory;
use App\Domains\Planner\Recognition\AiDailyQuota;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\AiUsageRecorder;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\KeywordLists;
use App\Domains\Webshop\ShopArticleTerms;

/**
 * A concept of search keywords, title, description, brand and product text for one article (TAK-0039, TAK-0463). Checks that AI is on and set
 * up, takes one request from the daily AI ceiling (given back when the service itself failed) and cleans the answer: the
 * keywords are added to the existing ones (no doubles, at most 500 characters), the description is one tidy line of at most
 * 160 characters. A brand only counts when it stands in the facts of the article, and a product text is only asked and given when the
 * article has fewer than MIN_TEXT_WORDS words. Nothing is saved: the admin sees the concept in the article form and chooses.
 */
final class SeoSuggestion
{
    public const int MAX_DESCRIPTION = 160;

    /** The limit of the field "Titel voor zoekmachines". */
    public const int MAX_TITLE = 70;

    public const int MAX_TEXT = 2000;

    /** A product text with fewer words counts as too short; the same number as in the suggestions on the screen (article-seo.ts). */
    public const int MIN_TEXT_WORDS = 30;

    public function __construct(private readonly ArticleDirectory $articles, private readonly Settings $settings, private readonly AiDailyQuota $quota, private readonly SeoSuggester $suggester, private readonly AiUsageRecorder $usage) {}

    /**
     * @return array{keywords: string, added: list<string>, seo_description: string, seo_title: string, brand: string, product_text: string, model: string}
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
        // A sub-article shows the brand and the product text of its group when it has none of its own.
        $group = $this->articles->groupOf($article->id);
        $groupBrand = $group === null ? null : ShopArticleTerms::query()->where('article_id', $group['id'])->value('brand');
        $text = self::line((string) $article->description);
        $text = $text === '' ? self::line($group['description'] ?? '') : $text;
        $categories = $this->articles->categories();
        $facts = [
            'code' => $article->code, 'name' => $article->name, 'brand' => $terms->brand ?? (is_string($groupBrand) ? $groupBrand : null),
            'category' => $categories[$article->category_id ?? '']['name'] ?? '',
            'description' => mb_substr($text, 0, 1500), 'wants_text' => self::words($text) < self::MIN_TEXT_WORDS,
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

        $known = implode("\n", [$article->code, $article->name, (string) $facts['brand'], $text, ...$specifications]);

        return [...self::clean($made['answer'], $existing, $article->name), ...self::texts($made['answer'], $known, $facts['wants_text']), 'model' => $made['model']];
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

        return ['keywords' => $merged, 'added' => $kept, 'seo_description' => self::shorten(self::line($answer['description'] ?? null), self::MAX_DESCRIPTION)];
    }

    /**
     * The title, the brand and the product text of the answer: cut at a whole word, a brand that is not in the facts is dropped,
     * and a product text only when it was asked.
     *
     * @param  array<mixed>  $answer
     * @param  string  $known  Every fact about the article, as text.
     * @return array{seo_title: string, brand: string, product_text: string}
     */
    public static function texts(array $answer, string $known, bool $wantsText): array
    {
        $brand = self::line($answer['brand'] ?? null);
        $isKnown = $brand !== '' && mb_strlen($brand) <= 60 && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($brand, '/').'(?![\p{L}\p{N}])/iu', $known) === 1;
        $text = is_string($answer['product_text'] ?? null) ? strip_tags($answer['product_text']) : '';
        $paragraphs = array_filter(array_map(self::line(...), preg_split('/\R\s*\R/u', $text) ?: []), static fn (string $paragraph): bool => $paragraph !== '');

        return [
            'seo_title' => self::shorten(self::line($answer['title'] ?? null), self::MAX_TITLE),
            'brand' => $isKnown ? $brand : '',
            'product_text' => $wantsText ? self::shorten(implode("\n\n", $paragraphs), self::MAX_TEXT) : '',
        ];
    }

    /** One tidy line of plain text; anything that is no text gives an empty line. */
    private static function line(mixed $value): string
    {
        return trim((string) preg_replace('/[\s\x00-\x1F\x7F]+/u', ' ', is_string($value) ? strip_tags($value) : ''));
    }

    private static function words(string $text): int
    {
        return $text === '' ? 0 : count(explode(' ', $text));
    }

    /** At most `$max` characters, cut at a whole word. */
    private static function shorten(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space === false ? $cut : mb_substr($cut, 0, $space), ' ,;:-');
    }
}
