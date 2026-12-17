<?php

namespace Tests\Unit\Pariteit;

/**
 * Canonical JSON for parity comparisons: keys of objects sorted, lists in their order, an empty object kept as {}.
 */
final class Canonical
{
    /** The canonical JSON of a value. */
    public static function json(mixed $value): string
    {
        return (string) json_encode(self::sorted($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** A value with the keys of every object sorted. */
    private static function sorted(mixed $item): mixed
    {
        if (is_object($item)) {
            $item = (array) $item;
            if ($item === []) {
                return new \stdClass;
            }
        }
        if (! is_array($item)) {
            return $item;
        }
        $item = array_map(self::sorted(...), $item);
        if (! array_is_list($item)) {
            ksort($item, SORT_STRING);
        }

        return $item;
    }
}
