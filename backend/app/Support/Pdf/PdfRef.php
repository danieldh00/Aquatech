<?php

namespace App\Support\Pdf;

/** An indirect reference `N G R`. */
final readonly class PdfRef
{
    public function __construct(public int $number, public int $generation) {}
}
