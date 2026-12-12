<?php

namespace App\Domains\Articles\Transfer;

/**
 * One column of the article file: the field it fills, its heading, other headings that are recognised, an example
 * and a short explanation for the sheet "Uitleg".
 */
final readonly class TransferField
{
    /**
     * @param  list<string>  $aliases
     */
    public function __construct(
        public string $key,
        public string $label,
        public array $aliases,
        public string $example,
        public string $hint,
        public bool $required = false,
    ) {}

    /** A heading as a comparable key: lower case, without accents, spaces, punctuation and a unit in brackets. */
    public static function headerKey(string $text): string
    {
        $text = (string) preg_replace('/\([^)]*\)/', '', $text);
        $plain = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $text);

        return (string) preg_replace('/[^a-z0-9]/', '', is_string($plain) ? $plain : mb_strtolower($text));
    }
}
