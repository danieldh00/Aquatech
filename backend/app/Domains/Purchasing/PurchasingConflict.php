<?php

namespace App\Domains\Purchasing;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A request that cannot be done in the current state of an order (wrong status, changed in the meantime, more received
 * than ordered). Rendered as 409 with a machine code and a Dutch message.
 */
final class PurchasingConflict extends RuntimeException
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
