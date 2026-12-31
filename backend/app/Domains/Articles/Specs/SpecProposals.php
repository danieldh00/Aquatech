<?php

namespace App\Domains\Articles\Specs;

use App\Domains\Articles\Specifications\SpecAttribute;
use App\Domains\Articles\Specifications\SpecValueFormat;

/**
 * Turns the answer of the AI into proposals for the fields of the block "Specificaties" (Melding: TAK-0631). Kept is
 * only what was asked and what the quoted line proves; a number is converted here, a choice must be one of the list.
 * A PDF goes before a photo. What needs a look gets a reason in `doubt`; nothing is stored.
 *
 * @phpstan-import-type SpecQuestion from ArticleSpecReader
 *
 * @phpstan-type SpecSource array{key: string, kind: string, name: string, article: string, ...}
 * @phpstan-type Proposal array{article: string, attribute: string, status: string, values: list<string>, text: string, source: string, kind: string, row: string, quote: string, converted: bool, doubt: string}
 */
final class SpecProposals
{
    public const string PDF = 'pdf';

    public const string PHOTO = 'foto';

    /** A page from the search results; its address is the name of the source. */
    public const string WEB = 'web';

    /** A value for the field. */
    public const string FOUND = 'found';

    /** Found, but not one of the choices of the attribute. */
    public const string NO_CHOICE = 'no_choice';

    /** The source has it, but not clear for which article: left empty. */
    public const string ROW_UNKNOWN = 'row_unknown';

    /**
     * @param  array<mixed>  $answer  ['values' => [...]] as in AnthropicArticleSpecReader::schema()
     * @param  list<SpecSource>  $files  files or web pages
     * @param  list<SpecQuestion>  $attributes
     * @param  list<string>  $articles  the keys that were asked
     * @return list<Proposal> at most one per article and attribute, with the keys of the question
     */
    public static function from(array $answer, array $files, array $attributes, array $articles): array
    {
        $files = array_column($files, null, 'key');
        $attributes = array_column($attributes, null, 'key');
        /** @var array<string, list<Proposal>> $byCell */
        $byCell = [];
        foreach (is_array($answer['values'] ?? null) ? $answer['values'] : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $field = static fn (string $name): string => self::text($row[$name] ?? null);
            $file = $files[$field('source')] ?? null;
            $attribute = $attributes[$field('attribute')] ?? null;
            $article = $field('article');
            // A photo or PDF of one variant says nothing about another one.
            if ($file === null || $attribute === null || ! in_array($article, $articles, true) || ($file['article'] !== '' && $file['article'] !== $article)) {
                continue;
            }
            $proposal = self::proposal($field, $attribute, $article, $file);
            if ($proposal !== null) {
                $byCell[$article.'.'.$attribute['key']][] = $proposal;
            }
        }

        return array_values(array_map(self::best(...), $byCell));
    }

    /**
     * @param  callable(string): string  $field
     * @param  SpecQuestion  $attribute
     * @param  SpecSource  $file
     * @return Proposal|null null when the source does not prove it
     */
    private static function proposal(callable $field, array $attribute, string $article, array $file): ?array
    {
        $base = [
            'article' => $article, 'attribute' => $attribute['key'], 'status' => self::FOUND, 'values' => [], 'text' => mb_substr($field('text'), 0, 200),
            'source' => $file['name'], 'kind' => $file['kind'], 'row' => mb_substr($field('row'), 0, 120), 'quote' => mb_substr($field('quote'), 0, 300),
            'converted' => false, 'doubt' => '',
        ];
        if ($field('certainty') === 'rij_onbekend') {
            return [...$base, 'status' => self::ROW_UNKNOWN];
        }
        $text = $field('text');
        if ($text === '' || $field('quote') === '' || ! SpecValidator::numbersIn($text, $field('quote'))) {
            return null;
        }
        // Without a number the words themselves have to stand in the quoted line.
        if (preg_match('/\d/', $text) !== 1 && ! self::contains($field('quote'), $text)) {
            return null;
        }
        if ($field('certainty') !== 'zeker') {
            $base['doubt'] = mb_substr($field('reason'), 0, 200) ?: 'De bron is niet duidelijk.';
        }

        return match ($attribute['type']) {
            SpecAttribute::NUMBER => self::number($base, $attribute, $field),
            SpecAttribute::CHOICE => self::choice($base, $attribute, $field('value')),
            default => self::plain($base, $attribute, $field('value')),
        };
    }

    /**
     * @param  Proposal  $base
     * @param  SpecQuestion  $attribute
     * @param  callable(string): string  $field
     * @return Proposal|null
     */
    private static function number(array $base, array $attribute, callable $field): ?array
    {
        if (! is_numeric($field('amount'))) {
            return null;
        }
        $amount = (float) $field('amount');
        $value = is_numeric($field('value')) ? (float) $field('value') : null;
        // An attribute without a unit often has it in its name: "Diameter (mm)".
        $unit = $attribute['unit'] !== '' ? $attribute['unit'] : (preg_match('/\(([^()]+)\)\s*$/u', $attribute['name'], $match) === 1 ? $match[1] : '');
        $converted = SpecUnit::convert($amount, $field('unit'), $unit);
        if ($converted === null) {
            $converted = $value ?? $amount;
            $base['doubt'] = $base['doubt'] ?: 'Controleer de eenheid: in de bron staat "'.$base['text'].'".';
        } elseif ($value !== null && abs($value - $converted) > 0.02 * max(abs($converted), 0.000001)) {
            $base['doubt'] = $base['doubt'] ?: 'Controleer de omrekening van "'.$base['text'].'".';
        }
        if (! self::reads($field('text'), abs($amount))) {
            $base['doubt'] = $base['doubt'] ?: 'Controleer het getal: in de bron staat "'.$base['text'].'".';
        }
        // With a comma: SpecValueFormat reads "5.125" as five thousand.
        $parsed = SpecValueFormat::parse($attribute, str_replace('.', ',', rtrim(rtrim(number_format($converted, 6, '.', ''), '0'), '.')));
        if (isset($parsed['error']) || ($parsed['values'] ?? []) === []) {
            return null;
        }

        return [...$base, 'values' => $parsed['values'], 'converted' => abs($converted - $amount) > 0.0000001];
    }

    /**
     * @param  Proposal  $base
     * @param  SpecQuestion  $attribute
     * @return Proposal
     */
    private static function choice(array $base, array $attribute, string $value): array
    {
        $parsed = SpecValueFormat::parse($attribute, $value);
        if (isset($parsed['error']) || ($parsed['values'] ?? []) === []) {
            return [...$base, 'status' => self::NO_CHOICE];
        }
        if (! SpecValidator::numbersIn(implode(' ', $parsed['values']), $base['text'])) {
            $base['doubt'] = $base['doubt'] ?: 'Controleer de keuze: in de bron staat "'.$base['text'].'".';
        }

        return [...$base, 'values' => $parsed['values']];
    }

    /**
     * A text or yes/no.
     *
     * @param  Proposal  $base
     * @param  SpecQuestion  $attribute
     * @return Proposal|null
     */
    private static function plain(array $base, array $attribute, string $value): ?array
    {
        // A text field gets the words of the source; ";" separates choices, a text keeps it as a comma.
        $parsed = SpecValueFormat::parse($attribute, $attribute['type'] === SpecAttribute::TEXT ? str_replace(';', ',', $value) : $value);
        if (isset($parsed['error']) || ($parsed['values'] ?? []) === []) {
            return null;
        }
        if ($attribute['type'] === SpecAttribute::TEXT
            && (! SpecValidator::numbersIn($value, $base['quote']) || (! self::contains($base['text'], $value) && ! self::contains($base['quote'], $value)))) {
            $base['doubt'] = $base['doubt'] ?: 'Controleer de waarde: in de bron staat "'.$base['text'].'".';
        }

        return [...$base, 'values' => $parsed['values']];
    }

    /**
     * The proposal to show for one field: a value before a remark, a PDF before a photo, sure before doubt. Another
     * source with another value makes it a doubt.
     *
     * @param  list<Proposal>  $proposals
     * @return Proposal
     */
    private static function best(array $proposals): array
    {
        $statuses = [self::FOUND => 0, self::NO_CHOICE => 1, self::ROW_UNKNOWN => 2];
        usort($proposals, static fn (array $left, array $right): int => [$statuses[$left['status']], $left['kind'] === self::PDF ? 0 : 1, $left['doubt'] === '' ? 0 : 1]
            <=> [$statuses[$right['status']], $right['kind'] === self::PDF ? 0 : 1, $right['doubt'] === '' ? 0 : 1]);
        $best = $proposals[0];
        foreach ($proposals as $other) {
            if ($best['doubt'] === '' && $other['status'] === self::FOUND && $other['values'] !== $best['values']) {
                $best['doubt'] = 'Er is ook een andere waarde gevonden: "'.$other['text'].'" in '.$other['source'].'.';
            }
        }

        return $best;
    }

    /** A field as text. The internet search has no enforced schema: there a number or yes/no can come as JSON number or boolean. */
    private static function text(mixed $value): string
    {
        return match (true) {
            is_string($value) => trim((string) preg_replace('/\s+/u', ' ', $value)),
            is_int($value), is_float($value) => (string) $value,
            is_bool($value) => $value ? 'ja' : 'nee',
            default => '',
        };
    }

    /** Whether the words stand in the line, whatever the capitals; not as a part of a longer word. */
    private static function contains(string $line, string $words): bool
    {
        return $words !== '' && preg_match('/(?<!\pL)'.preg_quote($words, '/').'(?!\pL)/iu', $line) === 1;
    }

    /**
     * Whether one of the numbers in the text is surely this amount. "1.500" is fifteen hundred in Dutch, so one and a half is
     * not sure. "1,250" is one and a quarter in Dutch and twelve hundred fifty in English data sheets: neither is sure.
     */
    private static function reads(string $text, float $amount): bool
    {
        preg_match_all('/\d{1,3}(?:([., ])\d{3})(?:\1\d{3})*(?:[.,]\d+)?(?!\d)|\d+(?:[.,]\d+)?/u', $text, $numbers);
        foreach ($numbers[0] as $number) {
            if (preg_match('/^[1-9]\d{0,2},\d{3}$/', $number) === 1) {
                continue;
            }
            $grouped = preg_match('/^([1-9]\d{0,2}(?:([., ])\d{3})(?:\2\d{3})*)(?:[.,](\d+))?$/', $number, $match) === 1;
            $read = $grouped ? preg_replace('/\D/', '', $match[1]).'.'.($match[3] ?? '0') : str_replace(',', '.', $number);
            if (abs((float) $read - $amount) < 0.0000001) {
                return true;
            }
        }

        return false;
    }
}
