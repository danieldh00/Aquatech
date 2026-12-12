<?php

namespace App\Domains\Purchasing;

/**
 * Turns a column of ids read from the database (typed as mixed) into a plain list of unique strings.
 */
final class Ids
{
    /**
     * @param  iterable<mixed>  $values
     * @return list<string>
     */
    public static function list(iterable $values): array
    {
        $ids = [];
        $seen = [];
        foreach ($values as $value) {
            if (is_string($value) && $value !== '' && ! isset($seen[$value])) {
                $seen[$value] = true;
                $ids[] = $value;
            }
        }

        return $ids;
    }
}
