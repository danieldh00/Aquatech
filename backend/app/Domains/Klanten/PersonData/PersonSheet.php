<?php

namespace App\Domains\Klanten\PersonData;

/**
 * One sheet of the access export: a name, a header row and the rows.
 */
final readonly class PersonSheet
{
    /**
     * @param  list<string>  $header
     * @param  list<list<scalar|null>>  $rows
     */
    public function __construct(
        public string $name,
        public array $header,
        public array $rows,
    ) {}
}
