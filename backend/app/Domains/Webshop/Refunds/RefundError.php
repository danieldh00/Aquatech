<?php

namespace App\Domains\Webshop\Refunds;

use RuntimeException;

/**
 * The provider could not be reached (try again later) or refused the refund for good (`permanent`, e.g. not enough
 * balance or already refunded). The message is short and has no secrets; it is shown to staff.
 */
final class RefundError extends RuntimeException
{
    public function __construct(string $message, public readonly bool $permanent = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
