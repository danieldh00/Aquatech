<?php

namespace App\Support\Pdf;

/**
 * A small, lenient PDF reader for PdfRebuild (Melding: TAK-0181): it finds every object by scanning the file for
 * `N G obj` (later definitions win, as an incremental update does), reads object streams (FlateDecode only) and parses
 * values into plain PHP: null, bool, int, float, PdfName, PdfString, PdfRef, list (array) and PdfDict / PdfStream.
 * Encrypted files and filters it cannot bound are left to PdfRebuild to refuse. Every loop is bounded, so a hostile
 * file costs at most a few seconds.
 */
final class PdfReader
{
    /** Nesting deeper than this (arrays in dictionaries in arrays...) is refused as hostile. */
    private const int MAX_DEPTH = 64;

    /** At most this many objects are read (a normal slip has a few hundred). */
    private const int MAX_OBJECTS = 20_000;

    /** White space as PDF defines it. */
    private const string SPACE = "\0\t\n\f\r ";

    /** Characters that end a name, number or keyword. */
    private const string DELIMITERS = "\0\t\n\f\r ()<>[]{}/%";

    /** @var array<int, mixed> parsed objects by number */
    private array $objects = [];

    /** @var array<int, int> per object number the place in the file where it was defined (for "later wins") */
    private array $placeOf = [];

    /** The trailer: the last trailer dictionary or cross-reference stream dictionary. */
    private ?PdfDict $trailer = null;

    private string $bytes;

    private int $position = 0;

    /**
     * @param  string  $bytes  The PDF.
     * @param  callable(string): ?string  $inflate  Unpacks FlateDecode data within bounds; null when it is no zlib data or too large.
     *
     * @throws PdfUnreadable
     */
    public function __construct(string $bytes, private readonly mixed $inflate)
    {
        $this->bytes = $bytes;
        $this->scan();
    }

    /** The trailer dictionary, or null when the file has none. */
    public function trailer(): ?PdfDict
    {
        return $this->trailer;
    }

    /**
     * Resolves a reference (once; a reference to a reference is followed a few times), other values come back as they are.
     */
    public function resolve(mixed $value): mixed
    {
        for ($hop = 0; $hop < 8 && $value instanceof PdfRef; $hop++) {
            $value = $this->objects[$value->number] ?? null;
        }

        return $value instanceof PdfRef ? null : $value;
    }

    /**
     * The first object whose dictionary has this /Type (used when the trailer has no /Root).
     */
    public function firstOfType(string $type): ?PdfRef
    {
        foreach ($this->objects as $number => $object) {
            $dict = $object instanceof PdfStream ? $object->dict : $object;
            if ($dict instanceof PdfDict && ($dict->get('Type') instanceof PdfName) && $dict->get('Type')->name === $type) {
                return new PdfRef($number, 0);
            }
        }

        return null;
    }

    /**
     * Finds and parses every object of the file, then the objects inside object streams.
     *
     * @throws PdfUnreadable
     */
    private function scan(): void
    {
        $length = strlen($this->bytes);
        $streams = [];
        $offset = 0;
        while ($offset < $length && preg_match('/(\d{1,10})[\0\t\n\f\r ]+(\d{1,5})[\0\t\n\f\r ]+obj(?![^\0\t\n\f\r ()<>\[\]{}\/%])/', $this->bytes, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = $match[0][1];
            $number = (int) $match[1][0];
            $this->position = $start + strlen($match[0][0]);
            if (count($this->objects) >= self::MAX_OBJECTS) {
                throw new PdfUnreadable('too many objects');
            }
            try {
                $value = $this->value(0);
            } catch (PdfUnreadable) {
                // A broken object: skip past its header and keep looking, as a lenient reader does.
                $offset = $this->position > $start ? $this->position : $start + 1;

                continue;
            }
            $this->skipSpace();
            if ($value instanceof PdfDict && $this->keyword('stream')) {
                $value = $this->streamBody($value);
                $this->skipSpace();
            }
            $this->keyword('endobj');
            $this->objects[$number] = $value;
            $this->placeOf[$number] = $start;
            if ($value instanceof PdfStream && self::typeOf($value->dict) === 'ObjStm') {
                $streams[$number] = $value;
            }
            if ($value instanceof PdfStream && self::typeOf($value->dict) === 'XRef') {
                $this->trailer = $value->dict;
            }
            $offset = max($this->position, $start + 1);
        }
        $this->readTrailerDictionaries();
        foreach ($streams as $number => $stream) {
            $this->readObjectStream($stream, $this->placeOf[$number] ?? 0);
        }
    }

    /**
     * The last `trailer << ... >>` dictionary wins over an earlier one or an earlier cross-reference stream.
     */
    private function readTrailerDictionaries(): void
    {
        $offset = 0;
        $best = null;
        $bestAt = -1;
        while (($at = strpos($this->bytes, 'trailer', $offset)) !== false) {
            $this->position = $at + 7;
            try {
                $value = $this->value(0);
                if ($value instanceof PdfDict) {
                    $best = $value;
                    $bestAt = $at;
                }
            } catch (PdfUnreadable) {
                // An unreadable trailer is ignored; another one or a cross-reference stream may do.
            }
            $offset = $at + 7;
        }
        $xrefAt = -1;
        foreach ($this->objects as $number => $object) {
            if ($object instanceof PdfStream && self::typeOf($object->dict) === 'XRef' && ($this->placeOf[$number] ?? -1) > $xrefAt) {
                $xrefAt = $this->placeOf[$number];
                $this->trailer = $object->dict;
            }
        }
        if ($best !== null && $bestAt > $xrefAt) {
            $this->trailer = $best;
        }
    }

    /**
     * Reads the objects packed in an object stream. An object defined directly later in the file wins over a packed one.
     *
     * @throws PdfUnreadable
     */
    private function readObjectStream(PdfStream $stream, int $streamAt): void
    {
        $data = $this->decoded($stream);
        if ($data === null) {
            // Skipping it would drop its objects (a font, an image) from the rebuilt file without anyone noticing.
            throw new PdfUnreadable('object stream cannot be read');
        }
        $count = $stream->dict->get('N');
        $first = $stream->dict->get('First');
        if (! is_int($count) || ! is_int($first) || $count < 0 || $count > self::MAX_OBJECTS || $first < 0 || $first > strlen($data)) {
            return;
        }
        $reader = clone $this;
        $reader->bytes = $data;
        $reader->position = 0;
        $pairs = [];
        for ($index = 0; $index < $count; $index++) {
            $number = $reader->value(0);
            $offset = $reader->value(0);
            if (! is_int($number) || ! is_int($offset)) {
                return;
            }
            $pairs[] = [$number, $offset];
        }
        foreach ($pairs as [$number, $offset]) {
            if (isset($this->placeOf[$number]) && $this->placeOf[$number] > $streamAt) {
                continue;
            }
            if (count($this->objects) >= self::MAX_OBJECTS && ! isset($this->objects[$number])) {
                throw new PdfUnreadable('too many objects');
            }
            $reader->position = $first + $offset;
            try {
                $this->objects[$number] = $reader->value(0);
                $this->placeOf[$number] = $streamAt;
            } catch (PdfUnreadable) {
                // A broken packed object stays missing.
            }
        }
    }

    /**
     * The data of a stream with only FlateDecode undone (a chain of FlateDecode is allowed), or null when it cannot be.
     */
    public function decoded(PdfStream $stream): ?string
    {
        $filter = $this->resolve($stream->dict->get('Filter'));
        $filters = $filter === null ? [] : ($filter instanceof PdfName ? [$filter] : (is_array($filter) ? $filter : [false]));
        $data = $stream->data;
        foreach ($filters as $one) {
            if (! $one instanceof PdfName || $one->name !== 'FlateDecode') {
                return null;
            }
            $data = ($this->inflate)($data);
            if ($data === null) {
                return null;
            }
        }
        if ($stream->dict->get('DecodeParms') !== null && $filters !== []) {
            return null;
        }

        return $data;
    }

    /**
     * The raw data of a stream that starts at the current position (after `stream`): the direct /Length when an
     * `endstream` follows it, else everything up to the next `endstream`.
     *
     * @throws PdfUnreadable
     */
    private function streamBody(PdfDict $dict): PdfStream
    {
        if (substr($this->bytes, $this->position, 2) === "\r\n") {
            $this->position += 2;
        } elseif (in_array(substr($this->bytes, $this->position, 1), ["\n", "\r"], true)) {
            $this->position++;
        }
        $start = $this->position;
        $length = $dict->get('Length');
        if (is_int($length) && $length >= 0 && $start + $length <= strlen($this->bytes)) {
            $after = $start + $length;
            $rest = ltrim(substr($this->bytes, $after, 32), self::SPACE);
            if (str_starts_with($rest, 'endstream')) {
                $this->position = $after;
                $this->skipSpace();
                $this->keyword('endstream');

                return new PdfStream($dict, substr($this->bytes, $start, $length));
            }
        }
        $end = strpos($this->bytes, 'endstream', $start);
        if ($end === false) {
            throw new PdfUnreadable('stream without end');
        }
        $data = substr($this->bytes, $start, $end - $start);
        if (str_ends_with($data, "\r\n")) {
            $data = substr($data, 0, -2);
        } elseif (str_ends_with($data, "\n") || str_ends_with($data, "\r")) {
            $data = substr($data, 0, -1);
        }
        $this->position = $end + 9;

        return new PdfStream($dict, $data);
    }

    /**
     * Parses one value at the current position.
     *
     * @throws PdfUnreadable
     */
    private function value(int $depth): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            throw new PdfUnreadable('nested too deep');
        }
        $this->skipSpace();
        $char = $this->bytes[$this->position] ?? '';
        if ($char === '') {
            throw new PdfUnreadable('unexpected end');
        }
        if ($char === '/') {
            return $this->name();
        }
        if ($char === '(') {
            return $this->literalString();
        }
        if ($char === '<' && ($this->bytes[$this->position + 1] ?? '') === '<') {
            return $this->dictionary($depth);
        }
        if ($char === '<') {
            return $this->hexString();
        }
        if ($char === '[') {
            $this->position++;
            $items = [];
            while (true) {
                $this->skipSpace();
                if (($this->bytes[$this->position] ?? '') === ']') {
                    $this->position++;

                    return $items;
                }
                $items[] = $this->value($depth + 1);
            }
        }
        if (strspn($char, '+-.0123456789') === 1) {
            return $this->numberOrReference();
        }
        $word = $this->word();

        return match ($word) {
            'true' => true,
            'false' => false,
            'null' => null,
            default => throw new PdfUnreadable('unexpected token'),
        };
    }

    /**
     * A dictionary `<< /Key value ... >>`.
     *
     * @throws PdfUnreadable
     */
    private function dictionary(int $depth): PdfDict
    {
        $this->position += 2;
        $entries = [];
        while (true) {
            $this->skipSpace();
            if (substr($this->bytes, $this->position, 2) === '>>') {
                $this->position += 2;

                return new PdfDict($entries);
            }
            $key = $this->value($depth + 1);
            if (! $key instanceof PdfName) {
                throw new PdfUnreadable('dictionary key is no name');
            }
            $entries[$key->name] = $this->value($depth + 1);
        }
    }

    /**
     * A number, or `N G R` when two integers and R follow.
     *
     * @throws PdfUnreadable
     */
    private function numberOrReference(): int|float|PdfRef
    {
        $first = $this->word();
        if (! is_numeric($first)) {
            throw new PdfUnreadable('bad number');
        }
        if (preg_match('/^\d+$/', $first) === 1 && preg_match('/\G[\0\t\n\f\r ]+(\d+)[\0\t\n\f\r ]+R(?![^\0\t\n\f\r ()<>\[\]{}\/%])/', $this->bytes, $match, 0, $this->position) === 1) {
            $this->position += strlen($match[0]);

            return new PdfRef((int) $first, (int) $match[1]);
        }

        return preg_match('/^[+-]?\d+$/', $first) === 1 && strlen($first) < 16 ? (int) $first : (float) $first;
    }

    /** A name, with #xx escapes undone. */
    private function name(): PdfName
    {
        $this->position++;
        $raw = $this->word();

        return new PdfName((string) preg_replace_callback('/#([0-9a-fA-F]{2})/', static fn (array $hex): string => chr(((int) hexdec($hex[1])) & 255), $raw));
    }

    /**
     * A literal string `( ... )` with balanced parentheses and backslash escapes.
     *
     * @throws PdfUnreadable
     */
    private function literalString(): PdfString
    {
        $this->position++;
        $out = '';
        $level = 1;
        $length = strlen($this->bytes);
        while ($this->position < $length) {
            $char = $this->bytes[$this->position++];
            if ($char === '\\') {
                $next = $this->bytes[$this->position++] ?? '';
                $map = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f", '(' => '(', ')' => ')', '\\' => '\\'];
                if (isset($map[$next])) {
                    $out .= $map[$next];
                } elseif (strspn($next, '01234567') === 1) {
                    $digits = $next.substr($this->bytes, $this->position, 2);
                    $octal = substr($digits, 0, strspn($digits, '01234567', 0, 3));
                    $this->position += strlen($octal) - 1;
                    $out .= chr(octdec($octal) & 255);
                } elseif ($next === "\r") {
                    if (($this->bytes[$this->position] ?? '') === "\n") {
                        $this->position++;
                    }
                } elseif ($next !== "\n") {
                    $out .= $next;
                }

                continue;
            }
            if ($char === '(') {
                $level++;
            } elseif ($char === ')' && --$level === 0) {
                return new PdfString($out);
            }
            $out .= $char;
        }
        throw new PdfUnreadable('string without end');
    }

    /**
     * A hex string `< ... >`.
     *
     * @throws PdfUnreadable
     */
    private function hexString(): PdfString
    {
        $end = strpos($this->bytes, '>', $this->position);
        if ($end === false) {
            throw new PdfUnreadable('hex string without end');
        }
        $hex = (string) preg_replace('/[^0-9a-fA-F]/', '', substr($this->bytes, $this->position + 1, $end - $this->position - 1));
        $this->position = $end + 1;
        if (strlen($hex) % 2 === 1) {
            $hex .= '0';
        }

        return new PdfString((string) hex2bin($hex));
    }

    /** The characters up to the next delimiter. */
    private function word(): string
    {
        $length = strcspn($this->bytes, self::DELIMITERS, $this->position);
        $word = substr($this->bytes, $this->position, $length);
        $this->position += $length;

        return $word;
    }

    /** Whether this keyword is at the current position; if so, the position moves past it. */
    private function keyword(string $keyword): bool
    {
        if (substr($this->bytes, $this->position, strlen($keyword)) !== $keyword) {
            return false;
        }
        $this->position += strlen($keyword);

        return true;
    }

    /** Skips white space and comments. */
    private function skipSpace(): void
    {
        $length = strlen($this->bytes);
        while ($this->position < $length) {
            $this->position += strspn($this->bytes, self::SPACE, $this->position);
            if (($this->bytes[$this->position] ?? '') !== '%') {
                return;
            }
            $this->position += strcspn($this->bytes, "\r\n", $this->position);
        }
    }

    /** The /Type of a dictionary, or ''. */
    private static function typeOf(PdfDict $dict): string
    {
        $type = $dict->get('Type');

        return $type instanceof PdfName ? $type->name : '';
    }
}
