<?php

namespace App\Support\Pdf;

/** A PDF name (/Type), without the slash and with #xx escapes undone. */
final readonly class PdfName
{
    public function __construct(public string $name) {}
}
