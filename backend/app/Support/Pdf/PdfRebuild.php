<?php

namespace App\Support\Pdf;

use Throwable;

/**
 * Checks an uploaded PDF and builds it again from its pages only (Melding: TAK-0181), the PHP counterpart of the old
 * storefront's inspectSlip (hub/backend/src/webshop/order-slips-worker.js, pdf-lib): same limits, same order of checks
 * and the same messages. Annotations, page actions, metadata, forms, outlines and everything else the pages do not
 * draw stay behind; what is copied (page boxes, resources and contents) is written as plain object text, so the
 * screen after it (OrderSlips::problem) sees every dictionary. Stream data is copied as it is, except that a text
 * encoding around it (ASCII85Decode, ASCIIHexDecode) is taken off; FlateDecode is only unpacked (bounded) to read object
 * streams and to recognise a decompression bomb before anything is parsed.
 */
final class PdfRebuild
{
    /** A page is at least and at most this size (points, 72 per inch): an A0 sheet is 2384 × 3370. */
    private const int MIN_PAGE_POINTS = 100;

    private const int MAX_PAGE_POINTS = 3400;

    /** At most this many bytes per unpacked stream, and for all streams together. */
    private const int MAX_STREAM_BYTES = 40 * 1024 * 1024;

    private const int MAX_TOTAL_BYTES = 80 * 1024 * 1024;

    /** At most this many streams are checked; more is suspicious. */
    private const int MAX_STREAMS = 500;

    /** A chain of FlateDecode is unpacked at most this many layers deep. */
    private const int MAX_LAYERS = 4;

    /** Page trees deeper than this are refused. */
    private const int MAX_TREE_DEPTH = 32;

    /** At most this many objects are copied into the new file. */
    private const int MAX_COPIED = 20_000;

    /** Filters that cannot be bounded here: a PDF that names one is refused (as in the storefront). */
    private const array UNSUPPORTED_FILTERS = ['RunLengthDecode', 'LZWDecode'];

    /** The keys of a page that are copied; the rest (annotations, actions, metadata, structure) stays behind. */
    private const array PAGE_KEYS = ['Resources', 'MediaBox', 'CropBox', 'BleedBox', 'TrimBox', 'ArtBox', 'Rotate', 'Contents', 'Group', 'UserUnit'];

    /** Keys left out of every copied dictionary: actions, links, attachments, forms, metadata and back references. */
    private const array DROPPED_KEYS = ['Annots', 'AA', 'A', 'OpenAction', 'Metadata', 'JS', 'JavaScript', 'URI', 'Launch', 'SubmitForm', 'ImportData', 'GoToR', 'GoToE', 'EmbeddedFile', 'EmbeddedFiles', 'RichMedia', 'XFA', 'AcroForm', 'Parent', 'PieceInfo'];

    /** The messages, the same as the storefront's (order-slips.js and order-slips-worker.js). */
    public const string EMPTY = 'Het bestand is leeg.';

    public const string NOT_PDF = 'Dit is geen PDF-bestand.';

    public const string UNSUPPORTED = 'Deze PDF gebruikt een compressie die niet wordt ondersteund. Sla het bestand opnieuw op als gewone PDF.';

    public const string BOMB = 'Deze PDF wordt te groot als hij wordt uitgepakt en is daarom niet toegestaan.';

    public const string UNREADABLE = "Deze PDF kan niet worden gelezen. Beveiligde (met wachtwoord) en beschadigde PDF's worden niet geaccepteerd.";

    public const string NO_PAGES = "De PDF heeft geen pagina's.";

    public const string PAGE_SIZE = 'De paginagrootte van de PDF is niet bruikbaar.';

    public const string UNUSABLE = 'Deze PDF kan niet worden verwerkt.';

    /** @var array<int, int> old object number → new object number */
    private array $numbers = [];

    /** @var list<int> old object numbers still to copy */
    private array $queue = [];

    private int $next = 3;

    /** Whether a text encoding was taken off a stream. */
    private bool $unwrapped = false;

    /**
     * @param  int  $maxBytes  At most this many bytes come out of the text encodings, all streams together.
     */
    private function __construct(private readonly PdfReader $reader, private int $maxBytes) {}

    /**
     * Checks and rebuilds the PDF.
     *
     * @param  string  $bytes  The received bytes.
     * @param  int  $maxBytes  At most this many bytes (before and after rebuilding).
     * @param  int  $maxPages  At most this many pages.
     * @param  string  $label  The name of the document in messages ("De pakbon").
     * @return array{bytes?: string, pages?: int, error?: string} The clean PDF and its page count, or a message.
     */
    public static function check(string $bytes, int $maxBytes, int $maxPages, string $label): array
    {
        if (strlen($bytes) < 64) {
            return ['error' => self::EMPTY];
        }
        if (strlen($bytes) > $maxBytes) {
            return ['error' => self::tooLarge($label, $maxBytes)];
        }
        if (! str_starts_with($bytes, '%PDF-')) {
            return ['error' => self::NOT_PDF];
        }
        if (self::usesUnsupportedFilter($bytes)) {
            return ['error' => self::UNSUPPORTED];
        }
        if (! self::streamsWithinLimits($bytes)) {
            return ['error' => self::BOMB];
        }
        try {
            $reader = new PdfReader($bytes, static fn (string $data): ?string => self::inflateWithin($data));
            $pages = self::pages($reader);
        } catch (Throwable) {
            return ['error' => self::UNREADABLE];
        }
        if ($pages === []) {
            return ['error' => self::NO_PAGES];
        }
        if (count($pages) > $maxPages) {
            return ['error' => "{$label} heeft te veel pagina's (hoogstens {$maxPages})."];
        }
        foreach ($pages as $page) {
            $size = self::sizeOf($reader, $page);
            if ($size === null) {
                return ['error' => self::UNUSABLE];
            }
            [$width, $height] = $size;
            if (! ($width >= self::MIN_PAGE_POINTS && $height >= self::MIN_PAGE_POINTS && $width <= self::MAX_PAGE_POINTS && $height <= self::MAX_PAGE_POINTS)) {
                return ['error' => self::PAGE_SIZE];
            }
        }
        try {
            $rebuild = new self($reader, $maxBytes);
            $clean = $rebuild->write($pages);
        } catch (Throwable) {
            return ['error' => self::UNUSABLE];
        }
        // What sat inside a text encoding was hidden from the checks above, so the result goes through them as well.
        if (self::usesUnsupportedFilter($clean, PdfAscii::FILTERS)) {
            return ['error' => self::UNSUPPORTED];
        }
        if ($rebuild->unwrapped && ! self::streamsWithinLimits($clean)) {
            return ['error' => self::BOMB];
        }
        if (strlen($clean) > $maxBytes) {
            return ['error' => self::tooLarge($label, $maxBytes)];
        }

        return ['bytes' => $clean, 'pages' => count($pages)];
    }

    /** "<label> is te groot (hoogstens N MB)." as the storefront writes the limit. */
    public static function tooLarge(string $label, int $maxBytes): string
    {
        $megabytes = $maxBytes / 1024 / 1024;
        $shown = floor($megabytes) === $megabytes ? (string) (int) $megabytes : rtrim(rtrim(number_format($megabytes, 6, '.', ''), '0'), '.');

        return "{$label} is te groot (hoogstens {$shown} MB).";
    }

    /**
     * Whether the raw file names a filter that cannot be bounded (also written with #xx), or a /Filter whose value is
     * not directly a name or an array of names (a reference could point into a compressed object stream).
     *
     * @param  list<string>  $also  More filters to refuse.
     */
    public static function usesUnsupportedFilter(string $bytes, array $also = []): bool
    {
        if (preg_match_all('#/[^\s\0/\[\]<>()%{}]+#', $bytes, $matches, PREG_OFFSET_CAPTURE) === false) {
            return true;
        }
        foreach ($matches[0] as [$raw, $offset]) {
            $name = (string) preg_replace_callback('/#([0-9a-fA-F]{2})/', static fn (array $hex): string => chr(((int) hexdec($hex[1])) & 255), substr($raw, 1));
            if (in_array($name, [...self::UNSUPPORTED_FILTERS, ...$also], true)) {
                return true;
            }
            if ($name === 'Filter' && ! self::filterIsDirect($bytes, $offset + strlen($raw))) {
                return true;
            }
        }

        return false;
    }

    /** Whether the value of a /Filter at this place is one name or an array of only names (white space and comments between). */
    private static function filterIsDirect(string $text, int $index): bool
    {
        $skip = static function (int $from) use ($text): int {
            if (preg_match('/\G(?:[\s\0]+|%[^\r\n]*)*/', $text, $match, 0, $from) === 1) {
                return $from + strlen($match[0]);
            }

            return $from;
        };
        $position = $skip($index);
        if (($text[$position] ?? '') === '/') {
            return true;
        }
        if (($text[$position] ?? '') !== '[') {
            return false;
        }
        $position = $skip($position + 1);
        for ($count = 0; $count < 50; $count++) {
            if (($text[$position] ?? '') === ']') {
                return true;
            }
            if (($text[$position] ?? '') !== '/' || preg_match('#\G/[^\s\0/\[\]<>()%{}]*#', $text, $match, 0, $position) !== 1) {
                return false;
            }
            $position = $skip($position + strlen($match[0]));
        }

        return false;
    }

    /**
     * Tries to unpack every stream within bounds (without trusting its dictionary), to recognise a decompression bomb.
     */
    public static function streamsWithinLimits(string $bytes): bool
    {
        $total = 0;
        $position = 0;
        $streams = 0;
        while (($start = strpos($bytes, 'stream', $position)) !== false) {
            $position = $start + 6;
            if ($start >= 3 && substr($bytes, $start - 3, 3) === 'end') {
                continue;
            }
            if (++$streams > self::MAX_STREAMS) {
                return false;
            }
            if (strpos($bytes, 'endstream', $position) === false) {
                return false;
            }
            for ($offset = 0; $offset <= 4; $offset++) {
                $unpacked = self::inflateLayers($bytes, $position + $offset);
                if ($unpacked === null) {
                    return false;
                }
                if ($unpacked > 0) {
                    $total += $unpacked;
                    break;
                }
            }
            if ($total > self::MAX_TOTAL_BYTES) {
                return false;
            }
        }

        return true;
    }

    /**
     * Unpacks layer after layer while the result is zlib data again, and counts all layers.
     *
     * @return int|null The bytes unpacked, 0 when it is no zlib data, null when a limit is passed.
     */
    private static function inflateLayers(string $bytes, int $start): ?int
    {
        $sum = 0;
        $current = null;
        for ($layer = 0; $layer <= self::MAX_LAYERS; $layer++) {
            [$state, $output] = $current === null ? self::inflate($bytes, $start) : self::inflate($current, 0);
            if ($state === 'big') {
                return null;
            }
            if ($state === 'none') {
                return $sum;
            }
            $sum += strlen($output);
            if ($sum > self::MAX_STREAM_BYTES) {
                return null;
            }
            $current = $output;
        }

        return null;
    }

    /**
     * Unpacks FlateDecode data for the reader, within the stream limit.
     *
     * @return string|null The data, or null when it is no zlib data or too large.
     */
    private static function inflateWithin(string $data): ?string
    {
        [$state, $output] = self::inflate($data, 0);

        return $state === 'ok' ? $output : null;
    }

    /**
     * Unpacks zlib data from a place in the bytes up to its own end (what follows is ignored), at most MAX_STREAM_BYTES.
     *
     * @return array{0: 'ok'|'none'|'big', 1: string}
     */
    private static function inflate(string $bytes, int $start): array
    {
        $context = inflate_init(ZLIB_ENCODING_DEFLATE);
        if ($context === false) {
            return ['none', ''];
        }
        $output = '';
        $length = strlen($bytes);
        for ($at = $start; $at < $length; $at += 65536) {
            $part = @inflate_add($context, substr($bytes, $at, 65536), ZLIB_SYNC_FLUSH);
            if ($part === false) {
                return ['none', ''];
            }
            $output .= $part;
            if (strlen($output) > self::MAX_STREAM_BYTES) {
                return ['big', ''];
            }
            if (inflate_get_status($context) === ZLIB_STREAM_END) {
                return ['ok', $output];
            }
        }

        // Data that ends before the zlib stream does is no usable zlib data (as Node's inflateSync).
        return ['none', ''];
    }

    /**
     * The leaf pages in order, each with the inherited attributes filled in.
     *
     * @return list<PdfDict>
     *
     * @throws PdfUnreadable
     */
    private static function pages(PdfReader $reader): array
    {
        $trailer = $reader->trailer();
        if ($trailer !== null && $trailer->get('Encrypt') !== null) {
            throw new PdfUnreadable('encrypted');
        }
        $root = $reader->resolve($trailer?->get('Root') ?? $reader->firstOfType('Catalog'));
        if (! $root instanceof PdfDict) {
            throw new PdfUnreadable('no catalog');
        }
        $tree = $reader->resolve($root->get('Pages'));
        if (! $tree instanceof PdfDict) {
            throw new PdfUnreadable('no page tree');
        }
        $pages = [];
        self::collect($reader, $tree, [], 0, $pages, []);

        return $pages;
    }

    /**
     * Walks a node of the page tree.
     *
     * @param  array<string, mixed>  $inherited  Resources, MediaBox, CropBox and Rotate from the nodes above.
     * @param  list<PdfDict>  $pages  The leaf pages found so far.
     * @param  list<PdfDict>  $path  The nodes above (against cycles).
     *
     * @throws PdfUnreadable
     */
    private static function collect(PdfReader $reader, PdfDict $node, array $inherited, int $depth, array &$pages, array $path): void
    {
        if ($depth > self::MAX_TREE_DEPTH || in_array($node, $path, true) || count($pages) > 1000) {
            throw new PdfUnreadable('bad page tree');
        }
        foreach (['Resources', 'MediaBox', 'CropBox', 'Rotate'] as $key) {
            if ($node->get($key) !== null) {
                $inherited[$key] = $node->get($key);
            }
        }
        $type = $node->get('Type');
        $kids = $reader->resolve($node->get('Kids'));
        if (($type instanceof PdfName && $type->name === 'Page') || ! is_array($kids)) {
            $pages[] = new PdfDict([...$inherited, ...$node->entries]);

            return;
        }
        foreach ($kids as $kid) {
            $child = $reader->resolve($kid);
            if ($child instanceof PdfDict) {
                self::collect($reader, $child, $inherited, $depth + 1, $pages, [...$path, $node]);
            }
        }
    }

    /**
     * Width and height of the media box (x2 − x1, y2 − y1, as pdf-lib's getSize), or null when the page has none.
     *
     * @return array{0: float, 1: float}|null
     */
    private static function sizeOf(PdfReader $reader, PdfDict $page): ?array
    {
        $box = $reader->resolve($page->get('MediaBox'));
        if (! is_array($box) || count($box) !== 4) {
            return null;
        }
        $numbers = array_map(static fn (mixed $value): mixed => $reader->resolve($value), array_values($box));
        foreach ($numbers as $number) {
            if (! is_int($number) && ! is_float($number)) {
                return null;
            }
        }

        /** @var list<int|float> $numbers */
        return [(float) ($numbers[2] - $numbers[0]), (float) ($numbers[3] - $numbers[1])];
    }

    /**
     * Writes the new PDF: catalog (1), page tree (2), the pages and every object they reach.
     *
     * @param  list<PdfDict>  $pages
     */
    private function write(array $pages): string
    {
        $bodies = [];
        $pageNumbers = [];
        foreach ($pages as $page) {
            $number = $this->next++;
            $pageNumbers[] = $number;
            $entries = ['Type' => new PdfName('Page'), 'Parent' => new PdfRef(2, 0)];
            foreach (self::PAGE_KEYS as $key) {
                if ($page->get($key) !== null) {
                    $entries[$key] = $this->copy($page->get($key), 0);
                }
            }
            $bodies[$number] = self::serialize(new PdfDict($entries));
        }
        while ($this->queue !== []) {
            $old = array_shift($this->queue);
            $object = $this->reader->resolve(new PdfRef($old, 0));
            if ($object instanceof PdfStream) {
                $type = $object->dict->get('Type');
                $bodies[$this->numbers[$old]] = $type instanceof PdfName && in_array($type->name, ['ObjStm', 'XRef'], true)
                    ? 'null'
                    : $this->streamText($object);
            } else {
                $bodies[$this->numbers[$old]] = self::serialize($this->copy($object, 0));
            }
        }
        $bodies[1] = '<</Type /Catalog /Pages 2 0 R>>';
        $bodies[2] = '<</Type /Pages /Kids ['.implode(' ', array_map(static fn (int $number): string => $number.' 0 R', $pageNumbers)).'] /Count '.count($pageNumbers).'>>';
        ksort($bodies);
        $out = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($bodies as $number => $body) {
            $offsets[$number] = strlen($out);
            $out .= $number." 0 obj\n".$body."\nendobj\n";
        }
        $size = max(array_keys($bodies)) + 1;
        $xref = strlen($out);
        $out .= "xref\n0 {$size}\n0000000000 65535 f \n";
        for ($number = 1; $number < $size; $number++) {
            $out .= isset($offsets[$number]) ? sprintf("%010d 00000 n \n", $offsets[$number]) : "0000000000 65535 f \n";
        }

        return $out."trailer\n<</Size {$size} /Root 1 0 R>>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /**
     * The stream without the text encodings around its data. Only the outer ones can be taken off: one behind another
     * filter stays, and is refused by the check on the result.
     *
     * @throws PdfUnreadable
     */
    private function withoutAscii(PdfStream $stream): PdfStream
    {
        $value = $stream->dict->get('Filter');
        $filters = is_array($value) ? array_values($value) : [$value];
        $outer = 0;
        $data = $stream->data;
        while (($filters[$outer] ?? null) instanceof PdfName && in_array($filters[$outer]->name, PdfAscii::FILTERS, true)) {
            $data = PdfAscii::decode($filters[$outer]->name, $data, $this->maxBytes);
            if ($data === null) {
                throw new PdfUnreadable('bad text encoding');
            }
            $this->maxBytes -= strlen($data);
            $outer++;
        }
        if ($outer === 0) {
            return $stream;
        }
        $this->unwrapped = true;
        $entries = $stream->dict->entries;
        $entries['Filter'] = array_slice($filters, $outer);
        // The parameters belong to the filters by position; the text encodings have none.
        $parameters = $this->reader->resolve($entries['DecodeParms'] ?? null);
        if (is_array($parameters)) {
            $entries['DecodeParms'] = array_slice(array_values($parameters), $outer);
        } elseif ($parameters !== null && $entries['Filter'] !== []) {
            throw new PdfUnreadable('parameters without position');
        }
        if ($entries['Filter'] === []) {
            unset($entries['Filter'], $entries['DecodeParms']);
        }

        return new PdfStream(new PdfDict($entries), $data);
    }

    /** A stream object as text: its copied dictionary with the real length, then its data. */
    private function streamText(PdfStream $stream): string
    {
        $stream = $this->withoutAscii($stream);
        $entries = [];
        foreach ($stream->dict->entries as $key => $value) {
            if (! in_array($key, self::DROPPED_KEYS, true) && $key !== 'Length') {
                $entries[$key] = $this->copy($value, 0);
            }
        }
        $entries['Length'] = strlen($stream->data);

        return self::serialize(new PdfDict($entries))."\nstream\n".$stream->data."\nendstream";
    }

    /**
     * Copies a value: references get a new number (and are queued), dropped keys stay behind.
     */
    private function copy(mixed $value, int $depth): mixed
    {
        if ($depth > 64) {
            throw new PdfUnreadable('nested too deep');
        }
        if ($value instanceof PdfRef) {
            if ($this->reader->resolve($value) === null) {
                return null;
            }
            if (! isset($this->numbers[$value->number])) {
                if (count($this->numbers) >= self::MAX_COPIED) {
                    throw new PdfUnreadable('too many objects');
                }
                $this->numbers[$value->number] = $this->next++;
                $this->queue[] = $value->number;
            }

            return new PdfRef($this->numbers[$value->number], 0);
        }
        if ($value instanceof PdfDict) {
            $entries = [];
            foreach ($value->entries as $key => $entry) {
                if (! in_array($key, self::DROPPED_KEYS, true)) {
                    $entries[$key] = $this->copy($entry, $depth + 1);
                }
            }

            return new PdfDict($entries);
        }
        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->copy($item, $depth + 1), array_values($value));
        }

        return $value instanceof PdfStream ? null : $value;
    }

    /** A value as PDF text. */
    private static function serialize(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            $value === true => 'true',
            $value === false => 'false',
            is_int($value) => (string) $value,
            is_float($value) => self::real($value),
            $value instanceof PdfName => self::name($value->name),
            $value instanceof PdfString => '<'.bin2hex($value->bytes).'>',
            $value instanceof PdfRef => $value->number.' '.$value->generation.' R',
            $value instanceof PdfDict => '<<'.implode(' ', array_map(static fn (string $key, mixed $entry): string => self::name($key).' '.self::serialize($entry), array_keys($value->entries), array_values($value->entries))).'>>',
            is_array($value) => '['.implode(' ', array_map(static fn (mixed $item): string => self::serialize($item), $value)).']',
            default => 'null',
        };
    }

    /** A real number without exponent. */
    private static function real(float $value): string
    {
        if (! is_finite($value)) {
            return '0';
        }
        $text = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');

        return $text === '-0' || $text === '' ? '0' : $text;
    }

    /** A name with every byte outside the regular characters written as #xx. */
    private static function name(string $name): string
    {
        $out = '/';
        foreach (str_split($name) as $char) {
            $code = ord($char);
            $out .= $code < 0x21 || $code > 0x7E || str_contains('#()<>[]{}/%', $char) ? sprintf('#%02X', $code) : $char;
        }

        return $out;
    }
}
