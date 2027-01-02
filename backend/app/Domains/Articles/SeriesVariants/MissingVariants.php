<?php

namespace App\Domains\Articles\SeriesVariants;

use App\Domains\Articles\Http\ArticleFields;
use App\Domains\Articles\Specs\SpecValidator;

/**
 * Checks which variants of a PDF are really not under the main product (Melding: TAK-0639). A name counts as the same
 * variant when all its parts stand at one existing variant, in any order and spelling ("S4-4/9 KIT" and "4/9 M KIT 230V").
 * What only looks like an existing one is reported with a doubt, so nothing is left out silently and nothing is added twice.
 * `title` and `value` are the proposed name and option value, empty when there is no proposal.
 *
 * @phpstan-type Missing array{name: string, source: string, doubt: string, title: string, value: string}
 */
final class MissingVariants
{
    private const int MAX = 60;

    /** A voltage, a power or a size is no type number. */
    private const string MEASURE = '/^[\d.\/]+(v|w|kw|pk|hp|a|bar|mm|cm|m|hz|l)$/';

    /**
     * @param  array<mixed>  $answer  of the AI
     * @param  array<string, string>  $files  name of each PDF by its key
     * @param  array<string, array{label: string, text: string, name?: string, value?: string}>  $existing  by article key: what people see, everything that names it, and its name and option value as the example for a new one
     * @param  list<string>  $unstocked  names that are not stocked
     * @param  string  $series  name of the main product and its brand: those words tell no variants apart
     * @return list<Missing>
     */
    public static function from(array $answer, array $files, array $existing, array $unstocked, string $series): array
    {
        $named = [];
        $titles = array_values(array_filter(array_column($existing, 'name')));
        $values = array_values(array_filter(array_column($existing, 'value')));
        foreach (is_array($answer['variants'] ?? null) ? $answer['variants'] : [] as $row) {
            $field = static fn (string $name): string => is_array($row) && is_scalar($row[$name] ?? null) ? trim(preg_replace('/\s+/u', ' ', (string) $row[$name]) ?? '') : '';
            $name = $field('name');
            // The source has to name it: the numbers of the name stand in the quoted line.
            if ($name === '' || mb_strlen($name) > SeriesVariant::MAX_NAME || ! isset($files[$field('source')]) || $field('quote') === '' || ! SpecValidator::numbersIn($name, $field('quote'))) {
                continue;
            }
            $named[] = ['name' => $name, 'source' => $files[$field('source')], 'like' => $field('like'), 'title' => VariantTitle::from($field('title'), $name, $field('quote').' '.$field('evidence'), $titles, ArticleFields::NAME_MAX),
                'value' => VariantTitle::from($field('value'), $name, $field('quote').' '.$field('evidence'), $values, ArticleFields::VALUE_MAX), 'reason' => $field('certainty') === 'zeker' ? '' : ($field('reason') ?: 'De PDF is niet duidelijk.')];
        }
        $known = array_map(static fn (array $variant): array => [...$variant, 'parts' => self::parts($variant['text'])], $existing);
        // The name of the series ("S4") tells no variants apart, and neither does a word that stands in every name.
        $words = array_values(array_filter(self::parts($series), self::isWord(...)));
        $names = array_map(static fn (array $row): array => array_values(array_diff(self::parts($row['name']), $words)), $named);
        $shared = self::shared($names);
        $common = [...$words, ...$shared];
        // To call a variant known, a shared word such as "KIT" does count when a variant has it: it may be just the difference.
        // The word that every name starts with is the series, also when one variant has it and the others do not.
        $first = array_unique(array_map(static fn (array $parts): string => $parts[0] ?? '', $names));
        $used = [];
        foreach ($known as $variant) {
            array_push($used, ...array_diff($variant['parts'], count($first) === 1 ? $first : []));
        }
        $unused = [...$words, ...array_diff($shared, $used)];
        $skip = array_map(static fn (string $name): string => self::key(self::without($name, $common)), $unstocked);

        $missing = [];
        foreach ($named as $row) {
            $key = self::key(self::without($row['name'], $common));
            if (isset($missing[$key]) || in_array($key, $skip, true)) {
                continue;
            }
            $parts = self::without($row['name'], $unused);
            $same = array_filter($known, static fn (array $variant): bool => array_diff($parts, $variant['parts']) === []);
            if ($same !== [] && self::isTelling($parts)) {
                continue;
            }
            $like = reset($same) ?: $known[$row['like']] ?? self::similar(self::without($row['name'], $common), $known);
            $missing[$key] = ['name' => $row['name'], 'source' => $row['source'], 'doubt' => mb_substr($like === null ? $row['reason'] : 'Lijkt op "'.$like['label'].'".', 0, 200), 'title' => $row['title'], 'value' => $row['value']];
        }

        return array_slice(array_values($missing), 0, self::MAX);
    }

    /**
     * Which of these names from a PDF stand as a whole at an article ("S4 4/9" at "Bronpomp 4/9 M KIT"), without the words that
     * tell no variants apart (Melding: TAK-0668).
     *
     * @param  list<string>  $names
     * @param  string  $text  everything that names the article
     * @return list<string>
     */
    public static function standingAt(array $names, string $text, string $series): array
    {
        $words = array_values(array_filter(self::parts($series), self::isWord(...)));
        $common = [...$words, ...self::shared(array_map(static fn (string $name): array => array_values(array_diff(self::parts($name), $words)), $names))];
        $own = self::parts($text);

        return array_values(array_filter($names, static function (string $name) use ($common, $own): bool {
            $parts = array_values(array_diff(self::parts($name), $common));

            return $parts !== [] && self::isTelling($parts) && array_diff($parts, $own) === [];
        }));
    }

    /**
     * One short number alone ("2") also stands in a power or a voltage, so that proves nothing.
     *
     * @param  list<string>  $parts
     */
    private static function isTelling(array $parts): bool
    {
        return count($parts) > 1 || preg_match('/^\d{1,2}$/', $parts[0] ?? '') !== 1;
    }

    /**
     * The parts of a name without these words, or all of them when nothing else is left.
     *
     * @param  list<string>  $words
     * @return list<string>
     */
    private static function without(string $text, array $words): array
    {
        return array_values(array_diff(self::parts($text), $words)) ?: self::parts($text);
    }

    /** A word or a series code ("KIT", "S4"); a type number ("4/9") or a measure ("230V") always tells something. */
    private static function isWord(string $part): bool
    {
        return preg_match('/\pL/u', $part) === 1 && ! str_contains($part, '/') && preg_match(self::MEASURE, $part) !== 1;
    }

    /**
     * The words that stand in every name, unless a name has nothing else ("4/9" next to "4/9 KIT").
     *
     * @param  list<list<string>>  $names
     * @return list<string>
     */
    private static function shared(array $names): array
    {
        $shared = count($names) > 1 ? array_values(array_filter(array_intersect(...$names), self::isWord(...))) : [];

        return array_any($names, static fn (array $parts): bool => array_diff($parts, $shared) === []) ? [] : $shared;
    }

    /**
     * An existing variant with the same type number ("8/15" in "8/15 KIT" and "8/15 T 400V"), also written as "8-15".
     *
     * @param  list<string>  $parts
     * @param  array<string, array{label: string, text: string, parts: list<string>}>  $known
     * @return array{label: string, text: string, parts: list<string>}|null
     */
    private static function similar(array $parts, array $known): ?array
    {
        $types = array_filter($parts, static fn (string $part): bool => preg_match('/\d\/\d|\pL\d|\d\pL/u', $part) === 1 && preg_match(self::MEASURE, $part) !== 1);
        $joined = self::joined(implode('', $parts));

        return array_find($known, static fn (array $variant): bool => array_intersect($types, $variant['parts']) !== []
            || (strlen($joined) > 1 && in_array($joined, array_map(self::joined(...), $variant['parts']), true)));
    }

    /**
     * The parts of a name in small letters: "S4 - 8 / 9 KIT" is s4, 8/9 and kit.
     *
     * @return list<string>
     */
    private static function parts(string $text): array
    {
        $text = preg_replace('/\s*\/\s*/u', '/', mb_strtolower($text)) ?? '';
        $parts = preg_split('/[^\pL\d\/.,]+/u', $text) ?: [];

        return array_values(array_unique(array_filter(array_map(static fn (string $part): string => str_replace(',', '.', trim($part, '.,/')), $parts), static fn (string $part): bool => $part !== '')));
    }

    /** @param list<string> $parts */
    private static function key(array $parts): string
    {
        sort($parts);

        return implode(' ', $parts);
    }

    private static function joined(string $text): string
    {
        return preg_replace('/[^\pL\d]+/u', '', $text) ?? '';
    }
}
