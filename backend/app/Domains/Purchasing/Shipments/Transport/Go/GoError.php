<?php

namespace App\Domains\Purchasing\Shipments\Transport\Go;

use RuntimeException;

/**
 * An error of the GO! link with a Dutch message that may be shown as is (GO!'s own error text included). `reason` is a
 * fixed code for the screen, such as `go_oversize` (units above the limits: register again with a confirmation).
 */
final class GoError extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly string $reason = 'go_error')
    {
        parent::__construct($message);
    }
}
