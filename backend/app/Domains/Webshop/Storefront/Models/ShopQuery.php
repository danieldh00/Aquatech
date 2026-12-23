<?php

namespace App\Domains\Webshop\Storefront\Models;

/**
 * The query string of a shop page read the way the old storefront read it (Express 4 with qs, `allowPrototypes`), so
 * a page built here sees the same values (Melding: TAK-0183): repeated keys and `key[]` become a list, `key[0]` a list
 * entry, `key[name]` an object, more than 20 entries an object, `+` a space and a broken %-escape stays as it was.
 *
 * The outcome is plain PHP: a string, a list (array_is_list) or an object (stdClass). Only the parts of qs that Express
 * uses with its default options are here.
 */
final class ShopQuery
{
    /** qs: arrayLimit. */
    private const int ARRAY_LIMIT = 20;

    /** qs: depth. */
    private const int DEPTH = 5;

    /** qs: parameterLimit. */
    private const int PARAMETER_LIMIT = 1000;

    /**
     * The parsed query. A whole-number key stays an int key, as PHP keeps it.
     *
     * @return array<int|string, mixed>
     */
    public static function parse(?string $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        $values = self::values($raw);
        $result = new QueryObject;
        foreach ($values as $key => $value) {
            $parsed = self::keys((string) $key, $value);
            if ($parsed !== null) {
                $merged = self::merge($result, $parsed);
                $result = $merged instanceof QueryObject ? $merged : $result;
            }
        }

        return (array) self::plain($result);
    }

    /**
     * parseValues: the pairs of the query string, a repeated key combined into a list.
     *
     * @return array<int|string, mixed>
     */
    private static function values(string $raw): array
    {
        $clean = str_ireplace(['%5B', '%5D'], ['[', ']'], $raw);
        $parts = array_slice(explode('&', $clean), 0, self::PARAMETER_LIMIT);
        $result = [];
        foreach ($parts as $part) {
            $bracketEquals = strpos($part, ']=');
            $position = $bracketEquals === false ? strpos($part, '=') : $bracketEquals + 1;
            if ($position === false) {
                $key = self::decode($part);
                $value = '';
            } else {
                $key = self::decode(substr($part, 0, $position));
                $value = self::decode(substr($part, $position + 1));
            }
            // A PHP array key "1" would turn into an integer: the key keeps a marker until it is split into segments.
            $slot = "\0".$key;
            if (array_key_exists($slot, $result)) {
                $result[$slot] = self::combine($result[$slot], $value);
            } else {
                $result[$slot] = $value;
            }
        }
        // Object.keys order: whole-number keys ascending first, then the others as they came.
        $keyed = new QueryObject;
        foreach ($result as $slot => $value) {
            $keyed->set(substr((string) $slot, 1), $value);
        }

        return $keyed->ordered();
    }

    /** qs utils.combine: two values as one list, an object once past the array limit. */
    private static function combine(mixed $first, mixed $second): mixed
    {
        if ($first instanceof QueryObject && $first->overflow !== null) {
            foreach ($second instanceof JsList ? $second->values() : [$second] as $value) {
                $first->overflow++;
                $first->set((string) $first->overflow, $value);
            }

            return $first;
        }
        $list = new JsList;
        foreach ([$first, $second] as $value) {
            if ($value instanceof JsList) {
                $list->append($value);
            } else {
                $list->push($value);
            }
        }
        if ($list->length > self::ARRAY_LIMIT) {
            return $list->toObject($list->length - 1);
        }

        return $list;
    }

    /** qs utils.decode: + as a space, then decodeURIComponent; a broken escape keeps the text. */
    private static function decode(string $text): string
    {
        $spaced = str_replace('+', ' ', $text);
        if (! str_contains($spaced, '%')) {
            return $spaced;
        }

        return JsValue::decodeComponent($spaced) ?? $spaced;
    }

    /** parseKeys: one key with its value as a nested value (null for an empty key). */
    private static function keys(string $key, mixed $value): mixed
    {
        if ($key === '') {
            return null;
        }
        $segments = self::segments($key);

        return self::nest($segments, $value);
    }

    /**
     * splitKeyIntoSegments: the parent and up to five bracket groups, the rest as one group.
     *
     * @return list<string>
     */
    private static function segments(string $key): array
    {
        $segments = [];
        $first = strpos($key, '[');
        $parent = $first === false ? $key : substr($key, 0, $first);
        if ($parent !== '') {
            $segments[] = $parent;
        }
        $length = strlen($key);
        $open = $first;
        $collected = 0;
        while ($open !== false && $collected < self::DEPTH) {
            $level = 1;
            $index = $open + 1;
            $close = -1;
            while ($index < $length && $close < 0) {
                if ($key[$index] === '[') {
                    $level++;
                } elseif ($key[$index] === ']') {
                    $level--;
                    if ($level === 0) {
                        $close = $index;
                    }
                }
                $index++;
            }
            if ($close < 0) {
                $segments[] = '['.substr($key, $open).']';

                return $segments;
            }
            $segments[] = substr($key, $open, $close + 1 - $open);
            $collected++;
            $open = strpos($key, '[', $close + 1);
        }
        if ($open !== false) {
            $segments[] = '['.substr($key, $open).']';
        }

        return $segments;
    }

    /**
     * parseObject: the value nested under the segments, from the inside out.
     *
     * @param  list<string>  $segments
     */
    private static function nest(array $segments, mixed $value): mixed
    {
        $leaf = $value;
        for ($index = count($segments) - 1; $index >= 0; $index--) {
            $root = $segments[$index];
            if ($root === '[]') {
                $leaf = $leaf instanceof QueryObject && $leaf->overflow !== null ? $leaf : self::combine(new JsList, $leaf);

                continue;
            }
            $clean = str_starts_with($root, '[') && str_ends_with($root, ']') ? substr($root, 1, -1) : $root;
            $number = JsValue::parseInt($clean);
            $validIndex = ! is_nan($number) && $root !== $clean && JsValue::numberString($number) === $clean && $number >= 0;
            if ($validIndex && $number < self::ARRAY_LIMIT) {
                $list = new JsList;
                $list->put((int) $number, $leaf);
                $leaf = $list;
            } elseif ($validIndex) {
                $object = new QueryObject;
                $object->set($clean, $leaf);
                $object->overflow = (int) $number;
                $leaf = $object;
            } elseif ($clean !== '__proto__') {
                $object = new QueryObject;
                $object->set($clean, $leaf);
                $leaf = $object;
            } else {
                $leaf = new QueryObject;
            }
        }

        return $leaf;
    }

    /** qs utils.merge, for the values this parser makes. */
    private static function merge(mixed $target, mixed $source): mixed
    {
        if ($source === '' || $source === null) {
            return $target;
        }
        if (is_string($source)) {
            if ($target instanceof JsList) {
                if ($target->length >= self::ARRAY_LIMIT) {
                    $copy = clone $target;
                    $copy->push($source);

                    return $copy->toObject($target->length);
                }
                $target->push($source);
            } elseif ($target instanceof QueryObject) {
                if ($target->overflow !== null) {
                    $target->overflow++;
                    $target->set((string) $target->overflow, $source);
                } elseif ($target->conflict !== null) {
                    // strictMerge (qs default): an object and a text side by side become a list.
                    $target->conflict++;
                    $target->set((string) $target->conflict, $source);
                } else {
                    $pair = new JsList;
                    $pair->push($target);
                    $pair->push($source);
                    $pair->conflict = 1;

                    return $pair;
                }
            } else {
                return self::combine($target, $source);
            }

            return $target;
        }
        if (! $target instanceof JsList && ! $target instanceof QueryObject) {
            if ($source instanceof QueryObject && $source->overflow !== null) {
                $result = new QueryObject;
                $result->set('0', $target);
                foreach ($source->ordered() as $key => $value) {
                    $result->set((string) ((int) $key + 1), $value);
                }
                $result->overflow = $source->overflow + 1;

                return $result;
            }
            $combined = new JsList;
            $combined->push($target);
            if ($source instanceof JsList) {
                $combined->append($source);
            } else {
                $combined->push($source);
            }

            return $combined->length > self::ARRAY_LIMIT ? $combined->toObject($combined->length - 1) : $combined;
        }
        if ($target instanceof JsList && $source instanceof JsList) {
            foreach ($source->items as $index => $item) {
                if (array_key_exists($index, $target->items)) {
                    $targetItem = $target->items[$index];
                    if (self::isObject($targetItem) && self::isObject($item)) {
                        $target->items[$index] = self::merge($targetItem, $item);
                    } else {
                        $target->push($item);
                    }
                } else {
                    $target->put($index, $item);
                }
            }

            return $target->length > self::ARRAY_LIMIT ? $target->toObject($target->length - 1) : $target;
        }
        $mergeTarget = $target;
        if ($target instanceof JsList) {
            $mergeTarget = $target->toObject(null);
            if ($target->conflict !== null) {
                $mergeTarget->conflict = $target->length - 1;
            }
        }
        assert($mergeTarget instanceof QueryObject);
        $sourceItems = [];
        if ($source instanceof JsList) {
            foreach ($source->items as $index => $item) {
                $sourceItems[(string) $index] = $item;
            }
        } elseif ($source instanceof QueryObject) {
            $sourceItems = $source->ordered();
        }
        foreach ($sourceItems as $key => $value) {
            $key = (string) $key;
            if ($mergeTarget->has($key)) {
                $mergeTarget->set($key, self::merge($mergeTarget->get($key), $value));
            } else {
                $mergeTarget->set($key, $value);
            }
            if ($source instanceof QueryObject && $source->overflow !== null && $mergeTarget->overflow === null) {
                $mergeTarget->overflow = max($source->overflow, $mergeTarget->maxIndex());
            }
            if ($mergeTarget->overflow !== null && preg_match('/^(0|[1-9]\d*)$/', $key) === 1 && (int) $key > $mergeTarget->overflow) {
                $mergeTarget->overflow = (int) $key;
            }
            if ($mergeTarget->conflict !== null && preg_match('/^-?(0|[1-9]\d*)$/', $key) === 1 && (int) $key > $mergeTarget->conflict) {
                $mergeTarget->conflict = (int) $key;
            }
        }

        return $mergeTarget;
    }

    /** Whether a parsed value is a JavaScript object (a list or an object). */
    private static function isObject(mixed $value): bool
    {
        return $value instanceof JsList || $value instanceof QueryObject;
    }

    /** compact and the plain outcome: lists without holes, objects as stdClass. */
    private static function plain(mixed $value): mixed
    {
        if ($value instanceof JsList) {
            return array_map(self::plain(...), $value->values());
        }
        if ($value instanceof QueryObject) {
            $object = new \stdClass;
            foreach ($value->ordered() as $key => $item) {
                // PHP has no property name that starts with a NUL byte; no page reads such a key.
                if (! str_starts_with((string) $key, "\0")) {
                    $object->{$key} = self::plain($item);
                }
            }

            return $object;
        }

        return $value;
    }
}
