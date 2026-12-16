<?php

namespace App\Domains\Webshop;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Audit\AuditLog;
use Illuminate\Support\Facades\DB;

/**
 * Moves keyword lists out of the description for search engines (TAK-0039): an article whose description for search
 * engines is a comma separated list (it has commas and no sentence-ending punctuation) gets that text as Zoekwoorden and an
 * empty description. The admin sees the candidates first (preview); applying recomputes each chosen article from the
 * database, never from what the preview showed. Words already in Zoekwoorden stay; the total stays within MAX_LENGTH.
 */
final class KeywordLists
{
    public const int MAX_LENGTH = 500;

    /** Most candidates in a preview or an apply at once. */
    public const int LIMIT = 500;

    public function __construct(private readonly ArticleDirectory $articles, private readonly AuditLog $audit) {}

    /**
     * Whether a description for search engines is a keyword list and not a sentence: it has a comma and no sentence-ending punctuation (a '.', '!' or '?' followed by whitespace or the end of the text).
     */
    public static function isKeywordList(string $text): bool
    {
        return str_contains($text, ',') && preg_match('/[.!?](\s|$)/u', $text) === 0;
    }

    /**
     * The new Zoekwoorden: the existing words first, then the words of the list, without doubles (case-insensitive),
     * cut at whole words to MAX_LENGTH characters.
     */
    public static function merge(?string $existing, string $list): string
    {
        $words = self::words($existing, $list);
        $out = '';
        foreach ($words as $word) {
            $next = $out === '' ? $word : $out.', '.$word;
            if (mb_strlen($next) > self::MAX_LENGTH) {
                break;
            }
            $out = $next;
        }

        return $out;
    }

    /**
     * Zoekwoorden as one tidy list: words trimmed, without empties and doubles (case-insensitive), joined with ", ".
     */
    public static function clean(string $list): string
    {
        return implode(', ', self::words(null, $list));
    }

    /**
     * Whether merging would cut words off at MAX_LENGTH.
     */
    public static function loses(?string $existing, string $list): bool
    {
        $merged = self::merge($existing, $list);

        return count(self::words($existing, $list)) !== ($merged === '' ? 0 : count(explode(', ', $merged)));
    }

    /**
     * The distinct words of the existing Zoekwoorden followed by the list, keyed by lowercase word.
     *
     * @return array<string, string>
     */
    private static function words(?string $existing, string $list): array
    {
        $words = [];
        foreach (explode(',', ($existing ?? '').','.$list) as $word) {
            $word = trim($word);
            if ($word !== '' && ! isset($words[mb_strtolower($word)])) {
                $words[mb_strtolower($word)] = $word;
            }
        }

        return $words;
    }

    /**
     * The articles that would change: code, name, the description now and the Zoekwoorden after.
     *
     * @return array{total: int, shown: int, items: list<array{article_id: string, code: string, name: string, seo_description: string, keywords_after: string}>}
     */
    public function preview(): array
    {
        $rows = $this->candidates(null);
        $total = count($rows);
        $rows = array_slice($rows, 0, self::LIMIT);
        $briefs = $this->articles->byIds(array_map(static fn (ShopArticleTerms $terms): string => $terms->article_id, $rows));
        $items = [];
        foreach ($rows as $terms) {
            $brief = $briefs[$terms->article_id] ?? null;
            $items[] = [
                'article_id' => $terms->article_id,
                'code' => $brief['code'] ?? '',
                'name' => $brief['name'] ?? '',
                'seo_description' => (string) $terms->seo_description,
                'keywords_after' => self::merge($terms->keywords, (string) $terms->seo_description),
            ];
        }
        usort($items, static fn (array $left, array $right): int => strnatcasecmp($left['code'], $right['code']));

        return ['total' => $total, 'shown' => count($items), 'items' => $items];
    }

    /**
     * Moves the list of each chosen article. An article that is no candidate (anymore), or whose words would not all fit in Zoekwoorden, is skipped.
     *
     * @param  list<string>  $articleIds
     * @return int how many articles were changed
     */
    public function apply(array $articleIds, string $actorId): int
    {
        $articleIds = array_slice(array_values(array_unique($articleIds)), 0, self::LIMIT);

        return DB::transaction(function () use ($articleIds, $actorId): int {
            $changed = 0;
            foreach ($this->candidates($articleIds, true) as $terms) {
                if (self::loses($terms->keywords, (string) $terms->seo_description)) {
                    continue;
                }
                $terms->forceFill([
                    'keywords' => self::merge($terms->keywords, (string) $terms->seo_description),
                    'seo_description' => null,
                ])->save();
                $changed++;
            }
            if ($changed > 0) {
                $this->audit->record('webshop.keyword_lists_moved', $actorId, ['articles' => $changed]);
            }

            return $changed;
        });
    }

    /**
     * @param  list<string>|null  $articleIds  only these articles, or all
     * @return list<ShopArticleTerms>
     */
    private function candidates(?array $articleIds, bool $lock = false): array
    {
        $query = ShopArticleTerms::query()->select(ShopArticleTerms::COLUMNS)
            ->whereNotNull('seo_description')->where('seo_description', 'like', '%,%')->orderBy('article_id');
        if ($articleIds !== null) {
            $query->whereIn('article_id', $articleIds);
        }
        if ($lock) {
            $query->lockForUpdate();
        }
        $found = [];
        foreach ($query->get() as $terms) {
            if (self::isKeywordList((string) $terms->seo_description)) {
                $found[] = $terms;
            }
        }

        return $found;
    }
}
