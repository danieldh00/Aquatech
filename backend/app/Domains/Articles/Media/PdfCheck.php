<?php

namespace App\Domains\Articles\Media;

/**
 * Checks a PDF before it is stored. This is a screen, not a rebuild: the file must look like a PDF and must not
 * name the active content that has no place in a data sheet. Names inside compressed object streams are not visible
 * here, so a document is always served as a download with a locked-down content policy (ADR 0041).
 */
final class PdfCheck
{
    public const int MAX_BYTES = 10_000_000;

    /** Names of active content: scripts, launching programs, attachments, embedded media and form submission. */
    private const array FORBIDDEN = ['/JavaScript', '/JS', '/Launch', '/EmbeddedFile', '/RichMedia', '/SubmitForm', '/ImportData'];

    /** Null when the PDF is fine; otherwise the key of the reason in lang/nl/articles.php. */
    public static function problem(string $bytes): ?string
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            return 'pdf_size';
        }
        if (! str_contains(substr($bytes, 0, 1024), '%PDF-') || ! str_contains(substr($bytes, -2048), '%%EOF')) {
            return 'pdf_invalid';
        }
        // Only the object text is searched: random bytes inside a compressed stream could spell /JS by chance.
        $text = self::withoutStreams($bytes);
        foreach (self::FORBIDDEN as $name) {
            // A name ends where a delimiter or white space follows, so /JS does not match /JSON-like words.
            if (preg_match('/'.preg_quote($name, '/').'(?![A-Za-z0-9])/', $text) === 1) {
                return 'pdf_active';
            }
        }

        return null;
    }

    /** The PDF without the content between `stream` and `endstream`. */
    private static function withoutStreams(string $bytes): string
    {
        $text = '';
        $position = 0;
        while (($start = strpos($bytes, 'stream', $position)) !== false) {
            $text .= substr($bytes, $position, $start - $position);
            $end = strpos($bytes, 'endstream', $start + 6);
            if ($end === false) {
                return $text;
            }
            $position = $end + 9;
        }

        return $text.substr($bytes, $position);
    }

    /** A safe file name: no path, only letters, digits and a few signs, ending in .pdf. */
    public static function safeName(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $base = preg_replace('/[^\p{L}\p{N} ._()-]+/u', '', $base) ?? '';
        $base = trim(preg_replace('/\.pdf$/i', '', $base) ?? '', ' .');

        return mb_substr($base === '' ? 'document' : $base, 0, 120).'.pdf';
    }
}
