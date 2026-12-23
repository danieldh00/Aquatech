<?php

namespace App\Support\Spreadsheet;

/**
 * Reads files out of a ZIP held in memory, with only PHP's built-in zlib functions. Built for uploads of other
 * people, so it is strict: a limit on the number of entries and on the inflated size of every file (zip bombs),
 * no encryption, and only the central directory is trusted.
 */
final class ZipReader
{
    private const int MAX_ENTRIES = 200;

    private const int MAX_FILE_BYTES = 16_000_000;

    /** @var array<string, array{method: int, packed: int, size: int, offset: int}> */
    private array $entries = [];

    public function __construct(private readonly string $bytes)
    {
        $this->readDirectory();
    }

    /**
     * The first four bytes as a number, which tells what kind of record starts here.
     */
    private function magic(string $record): int
    {
        $values = unpack('V', $record);

        return is_array($values) && is_int($values[1] ?? null) ? $values[1] : 0;
    }

    public function has(string $name): bool
    {
        return isset($this->entries[$name]);
    }

    /**
     * The inflated content of one file, or null when the file is not in the archive.
     */
    public function read(string $name): ?string
    {
        $entry = $this->entries[$name] ?? null;
        if ($entry === null) {
            return null;
        }
        if ($entry['size'] > self::MAX_FILE_BYTES) {
            throw new SpreadsheetException('Het bestand is te groot om te lezen.');
        }

        $header = substr($this->bytes, $entry['offset'], 30);
        if (strlen($header) < 30 || $this->magic($header) !== 0x04034B50) {
            throw new SpreadsheetException('Het bestand is beschadigd.');
        }
        /** @var array{name: int, extra: int} $lengths */
        $lengths = unpack('vname/vextra', substr($header, 26, 4));
        $start = $entry['offset'] + 30 + $lengths['name'] + $lengths['extra'];
        $packed = substr($this->bytes, $start, $entry['packed']);
        if (strlen($packed) !== $entry['packed']) {
            throw new SpreadsheetException('Het bestand is beschadigd.');
        }

        $content = match ($entry['method']) {
            0 => $packed,
            // Broken data gives a warning and false; the check below turns that into a clear message.
            8 => @gzinflate($packed, self::MAX_FILE_BYTES),
            default => throw new SpreadsheetException('Dit bestand gebruikt een niet ondersteunde compressie.'),
        };
        if (! is_string($content) || strlen($content) !== $entry['size']) {
            throw new SpreadsheetException('Het bestand is beschadigd.');
        }

        return $content;
    }

    private function readDirectory(): void
    {
        $length = strlen($this->bytes);
        $tail = substr($this->bytes, max(0, $length - 65_557));
        $position = strrpos($tail, "PK\x05\x06");
        if ($position === false || strlen($tail) - $position < 22) {
            throw new SpreadsheetException('Dit is geen Excel-bestand (.xlsx).');
        }
        /** @var array{count: int, size: int, offset: int} $end */
        $end = unpack('x10/vcount/Vsize/Voffset', substr($tail, $position, 22));
        if ($end['count'] > self::MAX_ENTRIES || $length < $end['offset'] + $end['size']) {
            throw new SpreadsheetException('Het bestand is beschadigd of te groot.');
        }

        $cursor = $end['offset'];
        for ($index = 0; $index < $end['count']; $index++) {
            $fixed = substr($this->bytes, $cursor, 46);
            if (strlen($fixed) < 46 || $this->magic($fixed) !== 0x02014B50) {
                throw new SpreadsheetException('Het bestand is beschadigd.');
            }
            /** @var array{flags: int, method: int, packed: int, size: int, name: int, extra: int, comment: int, offset: int} $row */
            $row = unpack('x8/vflags/vmethod/x4/x4/Vpacked/Vsize/vname/vextra/vcomment/x8/Voffset', $fixed);
            if (($row['flags'] & 0x1) !== 0) {
                throw new SpreadsheetException('Een beveiligd bestand kan niet worden gelezen.');
            }
            $name = substr($this->bytes, $cursor + 46, $row['name']);
            $this->entries[$name] = ['method' => $row['method'], 'packed' => $row['packed'], 'size' => $row['size'], 'offset' => $row['offset']];
            $cursor += 46 + $row['name'] + $row['extra'] + $row['comment'];
        }
    }
}
