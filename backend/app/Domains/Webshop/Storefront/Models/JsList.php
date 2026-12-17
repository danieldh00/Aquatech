<?php

namespace App\Domains\Webshop\Storefront\Models;

/** A JavaScript array while the query is parsed: entries by index, possibly with holes. */
final class JsList
{
    /** @var array<int, mixed> */
    public array $items = [];

    public int $length = 0;

    /** The last index of a strictMerge conflict (qs conflictChannel), or null. */
    public ?int $conflict = null;

    /** Adds a value at the end. */
    public function push(mixed $value): void
    {
        $this->items[$this->length] = $value;
        $this->length++;
    }

    /** [].concat: appends another list, holes kept in place. */
    public function append(self $other): void
    {
        foreach ($other->items as $index => $item) {
            $this->items[$this->length + $index] = $item;
        }
        $this->length += $other->length;
    }

    /** Sets a value at an index (the length grows past it). */
    public function put(int $index, mixed $value): void
    {
        $this->items[$index] = $value;
        ksort($this->items);
        $this->length = max($this->length, $index + 1);
    }

    /**
     * The entries in index order, holes left out (as [].concat and compact see them).
     *
     * @return list<mixed>
     */
    public function values(): array
    {
        ksort($this->items);

        return array_values($this->items);
    }

    /** arrayToObject, marked as overflow at the given index (null = not marked). */
    public function toObject(?int $overflow): QueryObject
    {
        $object = new QueryObject;
        ksort($this->items);
        foreach ($this->items as $index => $item) {
            $object->set((string) $index, $item);
        }
        $object->overflow = $overflow;

        return $object;
    }
}
