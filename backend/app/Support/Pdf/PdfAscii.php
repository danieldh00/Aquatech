<?php

namespace App\Support\Pdf;

/**
 * Undoes the two text encodings a PDF may put around a stream, ASCII85Decode and ASCIIHexDecode (Melding: TAK-0682).
 * They only write binary data as text, so the result is at most four times the input and can be bounded, unlike
 * LZWDecode and RunLengthDecode. Strict: data that is not exactly valid gives null.
 */
final class PdfAscii
{
    /** The filters this class undoes. */
    public const array FILTERS = ['ASCII85Decode', 'ASCIIHexDecode'];

    /** Characters per step; a multiple of five. */
    private const int CHUNK = 50_000;

    /**
     * @param  int  $maxBytes  At most this many bytes come out.
     * @return string|null The data without this encoding, or null when it is not valid or too large.
     */
    public static function decode(string $filter, string $data, int $maxBytes): ?string
    {
        $data = str_replace(["\0", "\t", "\n", "\f", "\r", ' '], '', $data);

        return match ($filter) {
            'ASCII85Decode' => self::base85($data, $maxBytes),
            'ASCIIHexDecode' => self::hex($data, $maxBytes),
            default => null,
        };
    }

    private static function hex(string $data, int $maxBytes): ?string
    {
        $digits = substr($data, 0, strcspn($data, '>'));
        if (strlen($digits) % 2 === 1) {
            $digits .= '0';
        }
        if ($digits === '') {
            return '';
        }

        return ctype_xdigit($digits) && strlen($digits) / 2 <= $maxBytes ? (string) hex2bin($digits) : null;
    }

    /** Groups of five characters are four bytes; `z` stands for four zero bytes and `~>` ends the data. */
    private static function base85(string $data, int $maxBytes): ?string
    {
        $end = strpos($data, '~');
        if ($end !== false) {
            if (($data[$end + 1] ?? '') !== '>') {
                return null;
            }
            $data = substr($data, 0, $end);
        }
        $length = strlen($data);
        $out = '';
        for ($position = 0; $position < $length;) {
            $zeros = strspn($data, 'z', $position);
            if ($zeros > 0) {
                if (strlen($out) + 4 * $zeros > $maxBytes) {
                    return null;
                }
                $out .= str_repeat("\0", 4 * $zeros);
                $position += $zeros;

                continue;
            }
            $part = substr($data, $position, strcspn($data, 'z', $position, self::CHUNK));
            $position += strlen($part);
            // Only the very last group may be shorter than five characters.
            $bytes = strlen($part) % 5 === 0 || $position === $length ? self::groups($part) : null;
            if ($bytes === null || strlen($out) + strlen($bytes) > $maxBytes) {
                return null;
            }
            $out .= $bytes;
        }

        return $out;
    }

    /** Whole groups, the last one possibly shorter. */
    private static function groups(string $part): ?string
    {
        if (strspn($part, implode('', range('!', 'u'))) !== strlen($part)) {
            return null;
        }
        $missing = (5 - strlen($part) % 5) % 5;
        // One character alone cannot hold a byte.
        if ($missing === 4) {
            return null;
        }
        $out = '';
        foreach (str_split($part.str_repeat('u', $missing), 5) as $group) {
            $value = 0;
            for ($index = 0; $index < 5; $index++) {
                $value = $value * 85 + ord($group[$index]) - 33;
            }
            if ($value > 0xFFFFFFFF) {
                return null;
            }
            $out .= pack('N', $value);
        }

        return $missing === 0 ? $out : substr($out, 0, -$missing);
    }
}
