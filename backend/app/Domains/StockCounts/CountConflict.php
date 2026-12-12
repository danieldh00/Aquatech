<?php

namespace App\Domains\StockCounts;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A count action that conflicts with the state of the count (another count runs, lines still open, closed meanwhile).
 * Rendered as 409 with a readable message and a fixed code the screen can act on.
 */
final class CountConflict extends RuntimeException
{
    public function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }

    /** Laravel renders the exception with this response. */
    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'code' => $this->reason], 409);
    }
}
