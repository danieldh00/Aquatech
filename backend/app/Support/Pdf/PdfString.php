<?php

namespace App\Support\Pdf;

/** A PDF string as its bytes (literal and hex strings alike). */
final readonly class PdfString
{
    public function __construct(public string $bytes) {}
}
