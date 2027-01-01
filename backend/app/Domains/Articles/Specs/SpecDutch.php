<?php

namespace App\Domains\Articles\Specs;

/**
 * Which texts on the screen are not Dutch yet, and what they become (Melding: TAK-0641). SpecWording knows the materials; the
 * rest is for the AI, whose answer counts only when every number of the text is still there.
 *
 * @phpstan-type Text array{attribute: string, text: string}
 * @phpstan-type Change array{attribute: string, text: string, dutch: string}
 */
final class SpecDutch
{
    /**
     * The texts that SpecWording cannot judge: with a word in it, and not a material it writes itself.
     *
     * @param  list<Text>  $texts
     * @return list<Text>
     */
    public static function unsure(array $texts): array
    {
        return array_values(array_filter($texts, static fn (array $row): bool => preg_match('/\pL{4}/u', $row['text']) === 1 && ! SpecWording::isMaterial($row['text'])));
    }

    /**
     * @param  list<Text>  $texts
     * @param  array<mixed>  $answer  of SpecTranslator, with the index in `unsure` as key
     * @return list<Change> only the texts that change
     */
    public static function changes(array $texts, array $answer): array
    {
        $translated = [];
        $unsure = self::unsure($texts);
        foreach (is_array($answer['texts'] ?? null) ? $answer['texts'] : [] as $row) {
            $from = is_array($row) && is_string($row['key'] ?? null) ? $unsure[(int) ltrim($row['key'], 't') - 1] ?? null : null;
            $dutch = is_array($row) && is_string($row['dutch'] ?? null) ? trim((string) preg_replace('/\s+/u', ' ', str_replace(';', ',', $row['dutch']))) : '';
            if ($from !== null && $dutch !== '' && mb_strlen($dutch) <= 200 && self::numbers($dutch) === self::numbers($from['text'])) {
                $translated[$from['attribute']][$from['text']] = $dutch;
            }
        }
        $changes = [];
        foreach ($texts as ['attribute' => $attribute, 'text' => $text]) {
            $dutch = SpecWording::dutch($translated[$attribute][$text] ?? $text);
            if ($dutch !== $text) {
                $changes[] = ['attribute' => $attribute, 'text' => $text, 'dutch' => $dutch];
            }
        }

        return $changes;
    }

    /** @return list<string> sorted: a translation may turn the words around */
    private static function numbers(string $text): array
    {
        preg_match_all('/\d+/', $text, $found);
        sort($found[0]);

        return $found[0];
    }
}
