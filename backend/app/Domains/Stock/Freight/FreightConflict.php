<?php

namespace App\Domains\Stock\Freight;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A freight booking that cannot be done (invoice already booked, nothing received). Rendered as 409 with a machine
 * code and a Dutch message; the transaction rolls back, so nothing is half written.
 */
final class FreightConflict extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'code' => $this->reason], 409);
    }
}
