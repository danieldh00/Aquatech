<?php

namespace App\Domains\Purchasing\Documents;

use RuntimeException;

/**
 * Reading a supplier document with the AI failed in a way the user should hear about: a code, a readable Dutch message
 * (never the key or the document) and the HTTP status of the answer.
 */
final class OrderDocumentFailed extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 502)
    {
        parent::__construct($message);
    }
}
