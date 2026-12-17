<?php

namespace App\Support\Pdf;

/** A stream object: its dictionary and its raw (still encoded) data. */
final readonly class PdfStream
{
    public function __construct(public PdfDict $dict, public string $data) {}
}
