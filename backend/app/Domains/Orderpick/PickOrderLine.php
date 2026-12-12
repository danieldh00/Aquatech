<?php

namespace App\Domains\Orderpick;

/**
 * One line of an order to pick. `code` is the cart code (ARTICLE or ARTICLE@PACKAGING), `stockPer` the base units
 * per ordered piece (the factor of a packaging, else 1). Quantities are whole ordered pieces.
 */
final readonly class PickOrderLine
{
    public function __construct(
        public string $id,
        public int $position,
        public ?string $articleId,
        public string $code,
        public string $baseCode,
        public string $name,
        public string $unit,
        public int $qty,
        public int $stockPer,
    ) {}

    /** The packaging code of a packaging line (the part after @), else null. */
    public function packagingCode(): ?string
    {
        $at = strpos($this->code, '@');

        return $at === false || $this->stockPer <= 1 ? null : substr($this->code, $at + 1);
    }
}
