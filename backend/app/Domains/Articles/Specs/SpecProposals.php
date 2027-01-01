<?php

namespace App\Domains\Articles\Specs;

use App\Domains\Articles\Specifications\SpecAttribute;
use App\Domains\Articles\Specifications\SpecValueFormat;

/**
 * Turns the answer of the AI into proposals for the fields of the block "Specificaties" (Melding: TAK-0631). Kept is
 * only what was asked and what the quoted line proves; a number is converted here, a choice must be one of the list.
 * The same fact gets the same spelling for every article (SpecWording). A PDF goes before a photo. What needs a look gets a reason in `doubt`; nothing is stored.
 *
 * @phpstan-import-type SpecQuestion from ArticleSpecReader
 *
 * @phpstan-type SpecSource array{key: string, kind: string, name: string, article: string, ...}
 * @phpstan-type Proposal array{article: string, attribute: string, status: string, values: list<string>, text: string, source: string, kind: string, row: string, quote: string, converted: bool, doubt: string, series: bool, option: string, options: list<array{label: string, values: list<string>, text: string, quote: string, converted: bool, doubt: string}>}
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

    /** The source has several rows for this article, such as two motors: the user picks one of `options` (Melding: TAK-0641). */
    public const string CHOOSE = 'choose';

    /** The AI gives a fact of the whole series once, with this as the article (Melding: TAK-0641). */
    public const string SERIES = 'alle';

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
        $found = [];
        foreach (is_array($answer['values'] ?? null) ? $answer['values'] : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $field = static fn (string $name): string => self::text($row[$name] ?? null);
            $file = $files[$field('source')] ?? null;
            $attribute = $attributes[$field('attribute')] ?? null;
            if ($file === null || $attribute === null) {
                continue;
            }
            $series = $field('article') === self::SERIES;
            foreach ($articles as $article) {
                // A photo or PDF of one variant says nothing about another one.
                if ((! $series && $field('article') !== $article) || ($file['article'] !== '' && $file['article'] !== $article)) {
                    continue;
                }
                $proposal = self::proposal($field, $attribute, $article, $file);
                if ($proposal !== null) {
                    $found[] = [...$proposal, 'series' => $series && $file['article'] === ''];
                }
            }
        }

        // Before the choice per field: what another source says about one article is no doubt at the others.
        /** @var array<string, non-empty-list<Proposal>> $byCell */
        $byCell = [];
        foreach (self::alike($found, $attributes) as $proposal) {
            $byCell[$proposal['article'].'.'.$proposal['attribute']][] = $proposal;
        }

        return array_map(self::pick(...), array_values($byCell));
    }

    /**
     * One proposal for a field. `option` names the row of a value when the source has several rows for the article: equal
     * values need no choice, different ones are for the user (Melding: TAK-0641).
     *
     * @param  non-empty-list<Proposal>  $proposals
     * @return Proposal
     */
    private static function pick(array $proposals): array
    {
        $best = self::best($proposals);
        if ($best['status'] !== self::FOUND || $best['option'] === '') {
            return $best;
        }
        $options = [];
        foreach ($proposals as $proposal) {
            // Only the rows of one source: another one may name them differently.
            if ($proposal['status'] === self::FOUND && $proposal['option'] !== '' && $proposal['source'] === $best['source'] && $proposal['series'] === $best['series']) {
                $options[$proposal['option']] ??= ['label' => $proposal['option'], 'values' => $proposal['values'], 'text' => $proposal['text'], 'quote' => $proposal['quote'], 'converted' => $proposal['converted'], 'doubt' => $proposal['doubt']];
            }
        }
        if (count(array_unique(array_map(static fn (array $option): string => implode(';', $option['values']), $options))) < 2) {
            return $best;
        }

        return [...$best, 'status' => self::CHOOSE, 'values' => [], 'text' => '', 'quote' => '', 'row' => '', 'converted' => false, 'doubt' => '', 'options' => array_values($options)];
    }

    /**
     * The same fact the same way for every article: one spelling, and a doubt about a line of the source counts for
     * every article that gets its value from that line (Melding: TAK-0641).
     *
     * @param  list<Proposal>  $proposals
     * @param  array<string, SpecQuestion>  $attributes
     * @return list<Proposal> in the same order
     */
    private static function alike(array $proposals, array $attributes): array
    {
        foreach ($attributes as $key => $attribute) {
            $own = array_filter($proposals, static fn (array $proposal): bool => $proposal['attribute'] === $key && $proposal['status'] === self::FOUND);
            if ($attribute['type'] === SpecAttribute::TEXT) {
                $own = array_combine(array_keys($own), SpecWording::align(array_values($own), $attribute['known'] ?? []));
            }
            $doubts = [];
            $line = static fn (array $proposal): string => json_encode([$proposal['values'], $proposal['source'], $proposal['quote']], JSON_THROW_ON_ERROR);
            foreach ($own as $proposal) {
                $doubts[$line($proposal)] = ($doubts[$line($proposal)] ?? '') ?: $proposal['doubt'];
            }
            foreach ($own as $index => $proposal) {
                $proposals[$index] = [...$proposal, 'doubt' => $proposal['doubt'] ?: $doubts[$line($proposal)]];
            }
        }

        return $proposals;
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
            'converted' => false, 'doubt' => '', 'series' => false, 'option' => mb_substr($field('option'), 0, 60), 'options' => [],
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
            SpecAttribute::RANGE => self::range($base, $attribute, $field),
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
     * The lowest and the highest number, each converted and checked like a number (Melding: TAK-0640).
     *
     * @param  Proposal  $base
     * @param  SpecQuestion  $attribute
     * @param  callable(string): string  $field
     * @return Proposal|null
     */
    private static function range(array $base, array $attribute, callable $field): ?array
    {
        $ends = [];
        foreach (['amount', 'amount_to'] as $name) {
            if ($name === 'amount_to' && $field($name) === '') {
                continue;
            }
            $end = self::number($base, $attribute, static fn (string $asked): string => match ($asked) {
                'amount' => $field($name),
                'value' => '',
                default => $field($asked),
            });
            if ($end === null) {
                return null;
            }
            $ends[] = $end;
        }
        $numbers = array_map(static fn (array $end): string => $end['values'][0] ?? '', $ends);
        $swapped = (float) $numbers[0] > (float) ($numbers[1] ?? $numbers[0]) ? 'Controleer het bereik: in de bron staat "'.$base['text'].'".' : '';
        usort($numbers, static fn (string $left, string $right): int => (float) $left <=> (float) $right);

        return [
            ...$base, 'values' => array_values(array_unique($numbers)), 'converted' => array_any($ends, static fn (array $end): bool => $end['converted']),
            'doubt' => $ends[0]['doubt'] ?: ($ends[1]['doubt'] ?? '') ?: $swapped,
        ];
    }

    /**
     * @param  Proposal  $base
     * @param  SpecQuestion  $attribute
     * @return Proposal
     */
    private static function choice(array $base, array $attribute, string $value): array
    {
        $parsed = SpecValueFormat::parse($attribute, $value);
        if (isset($parsed['error'])) {
            // Another spelling or language of a choice: "STAINLESS STEEL 304" is the choice "RVS 304".
            $same = array_filter($attribute['choices'], static fn (string $choice): bool => SpecWording::key($choice) === SpecWording::key($value));
            $parsed = $same === [] ? $parsed : ['values' => [reset($same)]];
        }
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
        if ($attribute['type'] === SpecAttribute::TEXT) {
            // ";" separates choices, a text keeps it as a comma.
            $value = SpecWording::dutch(str_replace(';', ',', $value));
        }
        $parsed = SpecValueFormat::parse($attribute, $value);
        if (isset($parsed['error']) || ($parsed['values'] ?? []) === []) {
            return null;
        }
        // A translation that SpecWording knows is as sure as the words of the source; any other one needs a look.
        if ($attribute['type'] === SpecAttribute::TEXT && (! SpecValidator::numbersIn($value, $base['quote'])
            || (SpecWording::key($value) !== SpecWording::key($base['text']) && ! array_any([$base['text'], $base['quote'], SpecWording::dutch($base['text']), SpecWording::dutch($base['quote'])], static fn (string $line): bool => self::contains($line, $value))))) {
            $base['doubt'] = $base['doubt'] ?: 'Controleer de waarde: in de bron staat "'.$base['text'].'".';
        }

        return [...$base, 'values' => $parsed['values']];
    }

    /**
     * The proposal to show for one field: a value before a remark, one of the article itself before one of the whole
     * series, a PDF before a photo, sure before doubt. Another source with another value makes it a doubt; in the same
     * source the article may differ from its series.
     *
     * @param  list<Proposal>  $proposals
     * @return Proposal
     */
    private static function best(array $proposals): array
    {
        usort($proposals, static fn (array $left, array $right): int => self::rank($left) <=> self::rank($right));
        $best = $proposals[0];
        foreach ($proposals as $other) {
            $differs = $other['series'] && ! $best['series'] && $other['source'] === $best['source'];
            if ($best['doubt'] === '' && ! $differs && $other['status'] === self::FOUND && self::facts($other) !== self::facts($best)) {
                $best['doubt'] = 'Er is ook een andere waarde gevonden: "'.$other['text'].'" in '.$other['source'].'.';
            }
        }

        return $best;
    }

    /**
     * @param  Proposal  $proposal
     * @return list<int> the lowest goes first
     */
    private static function rank(array $proposal): array
    {
        $status = [self::FOUND => 0, self::NO_CHOICE => 1, self::ROW_UNKNOWN => 2][$proposal['status']] ?? 2;

        return [$status, $proposal['series'] ? 1 : 0, $proposal['kind'] === self::PDF ? 0 : 1, $proposal['doubt'] === '' ? 0 : 1];
    }

    /**
     * @param  Proposal  $proposal
     * @return list<string>
     */
    private static function facts(array $proposal): array
    {
        return array_map(SpecWording::key(...), $proposal['values']);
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
