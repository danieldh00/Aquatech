<?php

namespace App\Domains\Articles\SeriesVariants;

use App\Domains\Articles\SubItems\ManufacturerNumber;

/**
 * The manufacturer numbers that the AI found in the PDFs of a main product (Melding: TAK-0643). They are only used to warn
 * at a number that stands at the wrong variant; nothing is filled in or stored by itself.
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
     * @return list<PdfNumber>
     */
    public static function from(array $answer, array $files, array $articles): array
    {
        $found = [];
        foreach (is_array($answer['numbers'] ?? null) ? $answer['numbers'] : [] as $row) {
            $field = static fn (string $name): string => is_array($row) && is_scalar($row[$name] ?? null) ? trim((string) $row[$name]) : '';
            $key = ManufacturerNumber::key($field('number'));
            // The number has to stand in the quoted line, so an invented one does not count.
            if ($key === '' || $field('name') === '' || ! isset($files[$field('source')]) || ! str_contains(self::plain($field('quote')), self::plain($field('number')))) {
                continue;
            }
            $number = ['number' => ManufacturerNumber::clean($field('number')), 'name' => mb_substr($field('name'), 0, SeriesVariant::MAX_NAME), 'article' => $articles[$field('article')] ?? null];
            // The same number at two variants proves nothing about either of them.
            $found[$key] = ! array_key_exists($key, $found) || $found[$key] === $number ? $number : null;
        }

        return array_slice(array_values(array_filter($found)), 0, self::MAX);
    }

    private static function plain(string $text): string
    {
        return mb_strtoupper((string) preg_replace('/\s/u', '', $text));
    }
}
