<?php

namespace App\Domains\Backups;

use Illuminate\Http\JsonResponse;
use RuntimeException;
use Throwable;

/**
 * A failure of the Google Drive copy (ADR 0115) with a code for the screen, a readable Dutch message and the HTTP
 * status of the answer. Never holds a token or the answer of Google.
 */
final class DriveError extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly int $status = 502, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /** The answer for the screen: the readable message and the code. */
    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'code' => $this->reason], $this->status);
    }
}
