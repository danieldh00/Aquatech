<?php

namespace App\Support\Spreadsheet;

/**
 * Builds a ZIP file in memory with only PHP's built-in zlib functions (the PHP image has no zip extension).
 * Entries are deflated; the time stamp is fixed so the same input gives the same bytes.
 */
final class ZipWriter
{
    /** 1980-01-01 00:00 in DOS date and time format. */
    private const int DOS_DATE = 0x0021;

    /** @var list<array{name: string, crc: int, packed: int, size: int, offset: int}> */
    private array $entries = [];

    private string $body = '';

    public function add(string $name, string $content): void
    {
        $packed = gzdeflate($content, 6);
        $packed = $packed === false ? '' : $packed;
        $crc = crc32($content);
        $offset = strlen($this->body);

        $this->body .= pack('VvvvvvVVVvv', 0x04034B50, 20, 0x0800, 8, 0, self::DOS_DATE, $crc, strlen($packed), strlen($content), strlen($name), 0)
            .$name.$packed;
        $this->entries[] = ['name' => $name, 'crc' => $crc, 'packed' => strlen($packed), 'size' => strlen($content), 'offset' => $offset];
    }

    public function build(): string
    {
        $directory = '';
        foreach ($this->entries as $entry) {
            $directory .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014B50, 20, 20, 0x0800, 8, 0, self::DOS_DATE, $entry['crc'], $entry['packed'], $entry['size'],
                strlen($entry['name']), 0, 0, 0, 0, 0, $entry['offset'],
            ).$entry['name'];
        }

        return $this->body.$directory.pack('VvvvvVVv', 0x06054B50, 0, 0, count($this->entries), count($this->entries), strlen($directory), strlen($this->body), 0);
    }
}
