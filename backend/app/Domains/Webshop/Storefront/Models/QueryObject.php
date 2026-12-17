<?php

namespace App\Domains\Webshop\Storefront\Models;

/** A JavaScript object while the query is parsed: keys in insertion order, integer keys first when read. */
final class QueryObject
{
    /** @var array<string, mixed> */
    public array $items = [];

    /** The highest index of an overflowed array (qs overflowChannel), or null. */
    public ?int $overflow = null;

    /** The last index of a strictMerge conflict (qs conflictChannel), or null. */
    public ?int $conflict = null;

    /** Sets a key. */
    public function set(string $key, mixed $value): void
    {
        $this->items["\0".$key] = $value;
    }

    /** Whether the object has a key. */
    public function has(string $key): bool
    {
        return array_key_exists("\0".$key, $this->items);
    }

    /** The value of a key (null without it). */
    public function get(string $key): mixed
    {
        return $this->items["\0".$key] ?? null;
    }

    /** The highest whole-number key, -1 without one. */
    public function maxIndex(): int
    {
        $max = -1;
        foreach (array_keys($this->ordered()) as $key) {
            if (preg_match('/^(0|[1-9]\d*)$/', (string) $key) === 1) {
                $max = max($max, (int) $key);
            }
        }

        return $max;
    }

    /**
     * The keys as JavaScript lists them: whole-number keys ascending first, then the others in insertion order. PHP keeps
     * a whole-number key as an int.
     *
     * @return array<int|string, mixed>
     */
    public function ordered(): array
    {
        $numbers = [];
        $others = [];
        foreach ($this->items as $slot => $value) {
            $key = substr((string) $slot, 1);
            if (preg_match('/^(0|[1-9]\d{0,9})$/', $key) === 1 && (int) $key < 4294967295) {
                $numbers[(int) $key] = $value;
            } else {
                $others[$key] = $value;
            }
        }
        ksort($numbers);

        return $numbers + $others;
    }
}
