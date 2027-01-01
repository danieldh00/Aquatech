<?php

namespace App\Domains\Articles\SeriesVariants;

use App\Domains\Articles\SubItems\ManufacturerNumber;

/**
 * The manufacturer numbers that the AI found in the PDFs of a main product (Melding: TAK-0643). They warn at a
 * number that stands at the wrong variant, and "Toevoegen" at a missing variant proposes its number; nothing is stored by itself.
 *
 * @phpstan-type PdfNumber array{number: string, name: string, article: string|null}
 */
final class PdfNumbers
{
    private const int MAX = 300;

    /**
     * @param  array<mixed>  $answer  of the AI
     * @param  array<string, string>  $files  name of each PDF by its key
     * @param  array<string, string>  $articles  article id by the key the AI knows it by
     * @param  array<string, string>  $added  name in the PDF by the id of the article that was made for it after the reading
     * @return list<PdfNumber>
     */
    public static function from(array $answer, array $files, array $articles, array $added = []): array
    {
        $made = array_flip(array_map(self::plain(...), $added));
        $found = [];
        foreach (is_array($answer['numbers'] ?? null) ? $answer['numbers'] : [] as $row) {
            $field = static fn (string $name): string => is_array($row) && is_scalar($row[$name] ?? null) ? trim((string) $row[$name]) : '';
            $key = ManufacturerNumber::key($field('number'));
            // The number has to stand in the quoted line, so an invented one does not count.
            if ($key === '' || $field('name') === '' || ! isset($files[$field('source')]) || mb_strlen($field('number')) > ManufacturerNumber::MAX || ! self::stands($field('number'), $field('quote'))) {
                continue;
            }
            $number = ['number' => ManufacturerNumber::clean($field('number')), 'name' => mb_substr($field('name'), 0, SeriesVariant::MAX_NAME), 'article' => $articles[$field('article')] ?? $made[self::plain($field('name'))] ?? null];
            // The same number at two variants proves nothing about either of them.
            if (! array_key_exists($key, $found)) {
                $found[$key] = $number;
            } elseif ($found[$key] !== null && ! self::sameVariant($found[$key], $number)) {
                $found[$key] = null;
            }
        }

        return array_slice(array_values(array_filter($found)), 0, self::MAX);
    }

    /** Whether the whole number stands in the line, with or without spaces in it: "6014" does not stand in "60141234". */
    private static function stands(string $number, string $line): bool
    {
        $characters = mb_str_split((string) preg_replace('/\s/u', '', $number));
        $pattern = implode('\s*', array_map(static fn (string $character): string => preg_quote($character, '/'), $characters));

        return preg_match('/(?<![\p{L}\p{N}])'.$pattern.'(?![\p{L}\p{N}])/iu', $line) === 1;
    }

    /**
     * Two PDFs may write one type in two ways, so the article decides when both have one.
     *
     * @param  PdfNumber  $one
     * @param  PdfNumber  $other
     */
    private static function sameVariant(array $one, array $other): bool
    {
        if ($one['article'] !== null && $other['article'] !== null) {
            return $one['article'] === $other['article'];
        }

        return self::plain($one['name']) === self::plain($other['name']);
    }

    private static function plain(string $name): string
    {
        return (string) preg_replace('/[^a-z0-9\/]+/', '', mb_strtolower($name));
    }
}
