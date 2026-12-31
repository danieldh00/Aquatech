<?php

namespace App\Domains\Articles\Specs;

/**
 * Keeps only the specifications that the supplied files prove: a known source file, a source sentence that contains
 * the value (a value without digits must appear in it as text; every number of a value with digits must appear in it). Names that the article already has are never
 * overwritten (own specifications go first). The kept rows carry their source and quote: they are drafts until an admin
 * accepts them (SpecDrafts).
 */
final class SpecValidator
{
    /** Longest list an article keeps (as in the article form). */
    public const int MAX_SPECS = 50;

    /**
     * @param  array<mixed>  $answer  the AI answer: ['specifications' => [{name, value, source, quote}]]
     * @param  list<string>  $fileNames
     * @param  list<array{name: string, value: string}>  $existing  the own specifications and the drafts that wait for a check
     * @return array{added: list<array{name: string, value: string, source: string, quote: string}>, skipped: int}
     */
    public static function validate(array $answer, array $fileNames, array $existing): array
    {
        $taken = [];
        foreach ($existing as $row) {
            $taken[mb_strtolower($row['name'])] = true;
        }
        $room = max(0, self::MAX_SPECS - count($existing));
        $added = [];
        $skipped = 0;
        $rows = is_array($answer['specifications'] ?? null) ? $answer['specifications'] : [];
        foreach ($rows as $row) {
            $name = is_array($row) && is_string($row['name'] ?? null) ? trim($row['name']) : '';
            $value = is_array($row) && is_string($row['value'] ?? null) ? trim($row['value']) : '';
            if ($name === '' || $value === '' || mb_strlen($name) > 60 || mb_strlen($value) > 200
                || isset($taken[mb_strtolower($name)]) || count($added) >= $room || ! self::proven($row, $value, $fileNames)) {
                $skipped++;

                continue;
            }
            $taken[mb_strtolower($name)] = true;
            $source = is_string($row['source'] ?? null) ? $row['source'] : '';
            $quote = is_string($row['quote'] ?? null) ? trim($row['quote']) : '';
            $added[] = ['name' => $name, 'value' => $value, 'source' => $source, 'quote' => mb_substr($quote, 0, 300)];
        }

        return ['added' => $added, 'skipped' => $skipped];
    }

    /**
     * @param  array<mixed>  $row
     * @param  list<string>  $fileNames
     */
    private static function proven(array $row, string $value, array $fileNames): bool
    {
        $source = is_string($row['source'] ?? null) ? $row['source'] : '';
        $quote = is_string($row['quote'] ?? null) ? mb_strtolower(trim($row['quote'])) : '';
        if ($quote === '' || ! in_array($source, $fileNames, true)) {
            return false;
        }
        $quote = (string) preg_replace('/\s+/u', ' ', $quote);
        preg_match_all('/\d+(?:[.,]\d+)*/', $value, $numbers);
        if ($numbers[0] === [] && ! str_contains($quote, mb_strtolower((string) preg_replace('/\s+/u', ' ', $value)))) {
            return false;
        }
        if (! self::numbersIn($value, $quote)) {
            return false;
        }
        // The letters of the value (units, names, also glued to a number as in 25mm) must be whole words of the sentence: m is not mm.
        preg_match_all('/\pL+/u', mb_strtolower($value), $runs);
        preg_match_all('/\pL+/u', $quote, $quoteRuns);
        foreach ($runs[0] as $run) {
            if (! in_array($run, $quoteRuns[0], true)) {
                return false;
            }
        }

        return true;
    }

    /** Whether every number of the value stands in the quote as a whole number: 2 is not found in 2,5 or 12. */
    public static function numbersIn(string $value, string $quote): bool
    {
        preg_match_all('/\d+(?:[.,]\d+)*/', $value, $numbers);
        foreach ($numbers[0] as $number) {
            if (! preg_match('/(?<![\d.,])'.preg_quote($number, '/').'(?![\d]|[.,]\d)/', $quote)) {
                return false;
            }
        }

        return true;
    }
}
