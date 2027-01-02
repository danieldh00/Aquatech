<?php

namespace App\Domains\Articles\Specs;

/**
 * One spelling for the same fact in a text field (Melding: TAK-0641). The AI is asked for Dutch and for one spelling; this is
 * the safety net for what data sheets of pumps write in many ways: stainless steel is always "RVS" with its grade, and
 * the common materials get their Dutch name.
 *
 * @phpstan-import-type Proposal from SpecProposals
 */
final class SpecWording
{
    /** Words for stainless steel, and the grade as AISI number with the letter that may follow. */
    private const string STAINLESS = '(?:stainless[\s-]*steel|roestvrij\s*staal|roestvast\s*staal|edelstahl|inox|rvs)';

    private const string GRADE = '(\d{3}(?:Ti|L|F)?)(?![\pL\d])';

    /** Only as the whole value: inside a sentence one translated word would leave half a translation. */
    private const array MATERIALS = [
        'cast iron' => 'Gietijzer', 'gusseisen' => 'Gietijzer', 'brass' => 'Messing', 'bronze' => 'Brons', 'aluminum' => 'Aluminium', 'ceramic' => 'Keramiek',
        'rubber' => 'Rubber', 'plastic' => 'Kunststof', 'steel' => 'Staal', 'galvanized steel' => 'Verzinkt staal', 'galvanised steel' => 'Verzinkt staal',
    ];

    /** "STAINLESS STEEL 304", "AISI 304" and "RVS (AISI 304)" are "RVS 304"; "Cast iron" is "Gietijzer". */
    public static function dutch(string $value): string
    {
        $material = self::MATERIALS[mb_strtolower(trim($value))] ?? null;
        if ($material !== null) {
            return $material;
        }

        $grade = static fn (mixed $digits): string => 'RVS '.self::grade(is_string($digits) ? $digits : '');

        return (string) preg_replace_callback_array([
            '/(?<!\pL)(?:'.self::STAINLESS.'[\s,-]*)?(\()?AISI[\s-]*'.self::GRADE.'(?(1)\))(?:[\s-]*'.self::STAINLESS.'(?!\pL))?/iu' => static fn (array $match): string => $grade($match[2]),
            '/(?<!\pL)'.self::STAINLESS.'[\s-]*'.self::GRADE.'/iu' => static fn (array $match): string => $grade($match[1]),
            '/(?<![\pL\d.,])((?:20[1-5]|3[0-4]\d|4[0-4]\d)(?:Ti|L|F)?)[\s-]+'.self::STAINLESS.'(?!\pL)/iu' => static fn (array $match): string => $grade($match[1]),
            '/(?<!\pL)'.self::STAINLESS.'(?!\pL)/iu' => static fn (): string => 'RVS',
        ], $value);
    }

    /** Whether the whole value is a material in the words of `dutch`, such as "RVS 304" or "Cast iron". */
    public static function isMaterial(string $value): bool
    {
        $dutch = self::dutch(trim($value));

        return in_array($dutch, self::MATERIALS, true) || preg_match('/^RVS(?: '.self::GRADE.')?$/u', $dutch) === 1;
    }

    /** The same for two spellings of one fact: no difference in capitals, and none in spaces or hyphens next to a letter. */
    public static function key(string $value): string
    {
        $key = mb_strtolower(rtrim(trim(self::dutch($value)), '.'));

        return (string) preg_replace(['/(?<=\pL)-(?=\pL)/u', '/(?<!\d)\s+|\s+(?!\d)/u'], '', $key);
    }

    /**
     * Gives the same fact the same spelling in all proposals of one text attribute: the first known spelling, otherwise the
     * most used one. Equal words in the source are one fact too, also when the AI wrote them down in two ways, unless they
     * name more than one value or the values have other numbers.
     *
     * @param  list<Proposal>  $proposals  of one attribute
     * @param  list<string>  $known  spellings in use, the most important one first
     * @return list<Proposal>
     */
    public static function align(array $proposals, array $known): array
    {
        $spelling = [];
        foreach ($known as $value) {
            $spelling[self::key($value)] ??= $value;
        }
        $isKnown = $spelling;
        $counts = array_count_values(array_map(static fn (array $proposal): string => $proposal['values'][0] ?? '', $proposals));
        arsort($counts);
        foreach (array_keys($counts) as $value) {
            $spelling[self::key((string) $value)] ??= (string) $value;
        }
        $proposals = array_map(static fn (array $proposal): array => $proposal['values'] === [] ? $proposal : [...$proposal, 'values' => [$spelling[self::key($proposal['values'][0])]]], $proposals);

        $bySource = [];
        foreach ($proposals as $proposal) {
            if ($proposal['values'] !== [] && ! self::hasAlternatives($proposal['text'])) {
                $bySource[self::key($proposal['text'])][] = $proposal;
            }
        }
        $chosen = [];
        foreach ($bySource as $words => $same) {
            $value = self::sameFact($same, $isKnown);
            if ($value !== null) {
                $chosen[$words] = $value;
            }
        }

        return array_map(static function (array $proposal) use ($chosen): array {
            $value = $proposal['values'] === [] || self::hasAlternatives($proposal['text']) ? null : $chosen[self::key($proposal['text'])] ?? null;
            if ($value === null || $value === $proposal['values'][0]) {
                return $proposal;
            }

            return [...$proposal, 'values' => [$value], 'doubt' => $proposal['doubt'] ?: 'Controleer de waarde: in de bron staat "'.$proposal['text'].'".'];
        }, $proposals);
    }

    /** Whether the words of the source name more than one value ("AISI 304 / AISI 316"): then two articles may really differ. */
    private static function hasAlternatives(string $text): bool
    {
        return preg_match('#[/|;]|(?<!\pL)(?:or|of|en|and)(?!\pL)#iu', $text) === 1;
    }

    /**
     * The one value for proposals with the same words in the source: with its number ("RVS 304" before "RVS"), then a
     * spelling in use, then one without doubt, then the most used. Null when the numbers differ: those are other facts.
     *
     * @param  non-empty-list<Proposal>  $same
     * @param  array<string, string>  $known
     */
    private static function sameFact(array $same, array $known): ?string
    {
        $values = array_map(static fn (array $proposal): string => $proposal['values'][0] ?? '', $same);
        if (count(array_unique(array_filter(array_map(self::numbers(...), $values), static fn (string $text): bool => $text !== ''))) > 1) {
            return null;
        }
        $used = array_count_values($values);
        $rank = [];
        foreach ($same as $index => $proposal) {
            $rank[$index] = [self::numbers($values[$index]) !== '', isset($known[self::key($values[$index])]), $proposal['doubt'] === '', $used[$values[$index]] ?? 0];
        }
        arsort($rank);

        return $values[array_key_first($rank)];
    }

    private static function numbers(string $value): string
    {
        return preg_match_all('/\d+(?:[.,]\d+)*/', $value, $found) > 0 ? implode(' ', $found[0]) : '';
    }

    private static function grade(string $grade): string
    {
        return str_ends_with(strtolower($grade), 'ti') ? substr($grade, 0, 3).'Ti' : strtoupper($grade);
    }
}
