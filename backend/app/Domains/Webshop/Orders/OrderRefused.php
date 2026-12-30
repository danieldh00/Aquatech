<?php

namespace App\Domains\Webshop\Orders;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A request about an order that cannot be done as asked; becomes a JSON answer with a code the shop can act on.
 */
final class OrderRefused extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public function __construct(public readonly int $status, public readonly string $reason, public readonly array $extra = [], ?string $message = null)
    {
        parent::__construct($message ?? __('webshop.'.$reason));
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'code' => $this->reason, ...$this->extra], $this->status);
    }
}
