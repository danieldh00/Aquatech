<?php

namespace App\Domains\Articles\SubItems;

/**
 * One row of the Subartikelen list as the screen sends it (Melding: TAK-0643): an existing sub-article with its number, or
 * (without an id) a new row with the texts typed so far.
 */
final readonly class SubItemRow
{
    public function __construct(
        /** The sub-article of the row; null for a new row. */
        public ?string $id,
        public string $number,
        public string $code = '',
        public string $name = '',
        public string $value = '',
        public string $diameter = '',
        public string $thread = '',
        /** The existing article the user chose to link for a doubtful row. */
        public ?string $linkId = null,
        /** The user saw the doubtful article and wants a new one. */
        public bool $confirmed = false,
    ) {}
}
