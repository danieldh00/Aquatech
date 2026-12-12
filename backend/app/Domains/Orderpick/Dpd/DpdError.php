<?php

namespace App\Domains\Orderpick\Dpd;

use RuntimeException;
use Throwable;

/**
 * A refusal of DPD or a failure to reach DPD. The message is readable for the picker and never contains the
 * password or the token.
 */
final class DpdError extends RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus = 0, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
