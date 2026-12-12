<?php

namespace Tests\Support;

/**
 * Test helper: the text a PDF made by App\Support\Pdf shows, read from its compressed page streams.
 */
final class PdfText
{
    /** All text strings of all pages, one per line (an escaped bracket stays escaped). */
    public static function of(string $pdf): string
    {
        $text = [];
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $streams);
        foreach ($streams[1] as $stream) {
            $content = @gzuncompress($stream);
            if ($content !== false && preg_match_all('/\((.*)\) Tj/', $content, $matches) > 0) {
                array_push($text, ...$matches[1]);
            }
        }

        return implode("\n", $text);
    }
}
