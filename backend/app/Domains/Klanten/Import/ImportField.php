<?php

namespace App\Domains\Klanten\Import;

/**
 * One column of the customer file: the field it fills, its heading, other headings that are recognised, an example
 * and a short explanation for the sheet "Uitleg".
 */
final readonly class ImportField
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

    /** A heading as a comparable key: lower case, without accents, spaces and punctuation ("E-mailadres" is "emailadres"). */
    public static function headerKey(string $text): string
    {
        $plain = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $text);

        return (string) preg_replace('/[^a-z0-9]/', '', is_string($plain) ? $plain : mb_strtolower($text));
    }
}
