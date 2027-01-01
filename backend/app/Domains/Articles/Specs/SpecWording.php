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
            '/(?<![\pL\d.,])'.self::GRADE.'[\s-]+'.self::STAINLESS.'(?!\pL)/iu' => static fn (array $match): string => $grade($match[1]),
            '/(?<!\pL)'.self::STAINLESS.'(?!\pL)/iu' => static fn (): string => 'RVS',
        ], $value);
    }

    /** The same for two spellings of one fact: no difference in capitals, and none in spaces or hyphens next to a letter. */
    public static function key(string $value): string
    {
        $key = mb_strtolower(rtrim(trim(self::dutch($value)), '.'));

        return (string) preg_replace(['/(?<=\pL)-(?=\pL)/u', '/(?<!\d)\s+|\s+(?!\d)/u'], '', $key);
    }

    /**
     * Gives the same fact the same spelling in all proposals of one text attribute: the first known spelling, otherwise the
     * most used one. Equal words in the source are one fact too, also when the AI wrote them down in two ways.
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

        // By the words of the source: a spelling in use goes first, then a value without doubt, then the most used one.
        $bySource = [];
        foreach ($proposals as $proposal) {
            if ($proposal['values'] !== []) {
                $bySource[self::key($proposal['text'])][] = $proposal;
            }
        }
        foreach ($bySource as $words => $same) {
            $used = array_count_values(array_map(static fn (array $proposal): string => $proposal['values'][0], $same));
            usort($same, static fn (array $left, array $right): int => [isset($isKnown[self::key($right['values'][0])]), $right['doubt'] === '', $used[$right['values'][0]]]
                <=> [isset($isKnown[self::key($left['values'][0])]), $left['doubt'] === '', $used[$left['values'][0]]]);
            $bySource[$words] = $same[0]['values'];
        }

        return array_map(static fn (array $proposal): array => $proposal['values'] === [] ? $proposal : [...$proposal, 'values' => $bySource[self::key($proposal['text'])]], $proposals);
    }

    private static function grade(string $grade): string
    {
        return str_ends_with(strtolower($grade), 'ti') ? substr($grade, 0, 3).'Ti' : strtoupper($grade);
    }
}
