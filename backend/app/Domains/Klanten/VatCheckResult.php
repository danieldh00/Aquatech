<?php

namespace App\Domains\Klanten;

use Carbon\CarbonImmutable;

/**
 * The answer of one VIES check: geldig, ongeldig or onbereikbaar, with the name VIES knows (may be empty).
 */
final readonly class VatCheckResult
{
    public const string VALID = 'geldig';

    public const string INVALID = 'ongeldig';

    public const string UNREACHABLE = 'onbereikbaar';

    public function __construct(
        public string $status,
        public CarbonImmutable $checkedAt,
        public string $name = '',
    ) {}
}
