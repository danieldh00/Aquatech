<?php

namespace App\Support\Pdf;

/** A PDF dictionary: entries by name (without the slash). */
final readonly class PdfDict
{
    /**
     * @param  array<string, mixed>  $entries
     */
    public function __construct(public array $entries) {}

    /** The value of a key, or null. */
    public function get(string $key): mixed
    {
        return $this->entries[$key] ?? null;
    }
}
