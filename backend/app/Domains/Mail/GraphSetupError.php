<?php

namespace App\Domains\Mail;

use RuntimeException;

/** A failed step of the automatic Microsoft 365 mail setup, with a Dutch message for the administrator. */
final class GraphSetupError extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 502)
    {
        parent::__construct($message);
    }
}
