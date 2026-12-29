<?php

namespace App\Domains\Auth\Microsoft;

use RuntimeException;

/** A refused or failed Microsoft sign-in. The reason is a key of lang/nl/microsoft.php and goes into the audit log. */
final class MicrosoftSignInError extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct(__('microsoft.'.$reason));
    }
}
