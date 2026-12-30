<?php

namespace App\Domains\Mail;

use RuntimeException;

/**
 * A failed step of the automatic Microsoft setup (mail and signing in), with a Dutch message for the administrator.
 *
 * Never a 5xx: the app shows the message of a refusal with a code only for 403, 409 and 422, and Cloudflare replaces the body of a
 * 502 by its own page, so the reason would be lost (Melding: TAK-0580).
 */
final class GraphSetupError extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
