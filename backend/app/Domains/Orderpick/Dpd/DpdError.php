<?php

namespace App\Domains\Orderpick\Dpd;

use RuntimeException;
use Throwable;

/**
 * A refusal of DPD or a failure to reach DPD. The message is readable for the picker and never contains the
 * password or the token. `maybeMade`: the parcel may exist at DPD although no usable answer came back.
 */
final class DpdError extends RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus = 0, ?Throwable $previous = null, public readonly bool $maybeMade = false)
    {
        parent::__construct($message, 0, $previous);
    }
}
