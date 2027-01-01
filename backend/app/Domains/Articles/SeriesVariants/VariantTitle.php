<?php

namespace App\Domains\Articles\SeriesVariants;

use App\Domains\Articles\Specs\SpecValidator;

/**
 * Checks the name or option value that the AI proposes for a variant of a PDF (Melding: TAK-0639). It follows the existing
 * sub-articles, but a number that the PDF does not have at this variant is not taken over as a fact: it gets a mark such as
 * "[230V?]", and so does a unit without a number. Someone fills that in before the variant is saved.
 */
final class VariantTitle
{
    /** A part that still has to be filled in: "[?]", "[230V of 400V?]". */
    public const string MARK = '/\[[^\[\]]*\?\]/u';

    /** A unit that says nothing without a number in front of it. */
    private const string UNIT = '/^(kw|pk|hp|v|volt)$/i';

    /**
     * @param  string  $type  the variant as the PDF names it
     * @param  string  $evidence  the lines of the PDF about it
     * @param  list<string>  $examples  the same text of the existing sub-articles
     */
    public static function from(string $proposal, string $type, string $evidence, array $examples, int $max): string
    {
        $type = self::commas($type);
        // Brackets always mean that it is not certain, also when the AI forgets the question mark.
        $proposal = preg_replace('/\[([^\[\]?]*)\]/u', '[$1?]', $proposal) ?? '';
        // The numbers of the type name prove nothing about a power or a voltage: 2 stands in "2/10" too.
        $evidence = str_ireplace($type, ' ', self::commas($evidence));
        $typeParts = self::parts($type);
        $fixed = $examples === [] ? [] : array_intersect(...array_map(static fn (string $example): array => self::parts(self::commas($example)), [...$examples, $examples[0]]));
        $words = [];
        $number = false;
        foreach (self::parts(self::commas($proposal)) as $word) {
            $bare = trim($word, '-–,;:()|');
            if (preg_match(self::MARK, $word) === 1) {
                $number = true;
            } elseif (preg_match('/\d/', $word) === 1) {
                // "230V" and "2/10" are no number for the unit after it.
                $number = preg_match('/^[\d,]+$/', $bare) === 1;
                // A series code that every sub-article has ("S4") is no measure; a shared "230V" still has to stand in the PDF.
                $known = in_array($bare, $typeParts, true) || (in_array($word, $fixed, true) && preg_match('/^\pL/u', $bare) === 1);
                if (! $known && ! SpecValidator::numbersIn($bare, $evidence)) {
                    $word = str_replace($bare, "[{$bare}?]", $word);
                }
            } elseif (preg_match(self::UNIT, $bare) === 1) {
                $word = $number ? $word : '[?] '.$word;
                $number = false;
            } else {
                $number = false;
            }
            $words[] = $word;
        }
        $text = implode(' ', $words);

        // Cut off it would be wrong without anyone noticing.
        return mb_strlen($text) > $max ? '' : $text;
    }

    /** The name of the first sub-article, when there is no example: "Bronpomp S4" with "S4 8/9" becomes "Bronpomp S4 8/9". */
    public static function first(string $group, string $name): string
    {
        $rest = array_udiff(explode(' ', $name), explode(' ', $group), static fn (string $left, string $right): int => mb_strtolower($left) <=> mb_strtolower($right));

        return trim($group.' '.($rest === [] ? $name : implode(' ', $rest)));
    }

    /** @return list<string> the words; a mark is one word */
    private static function parts(string $text): array
    {
        preg_match_all('/\[[^\[\]]*\?\]\S*|\S+/u', $text, $found);

        return $found[0];
    }

    private static function commas(string $text): string
    {
        return preg_replace('/(?<=\d)\.(?=\d)/', ',', $text) ?? '';
    }
}
