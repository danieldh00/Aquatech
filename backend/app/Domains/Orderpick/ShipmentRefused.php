<?php

namespace App\Domains\Orderpick;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A pick, packing slip or label that cannot be done as asked; becomes a JSON answer with a code the app can act on.
 */
final class ShipmentRefused extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $extra
     * @param  array<string, string|int>  $replace
     */
    public function __construct(public readonly int $status, public readonly string $reason, public readonly array $extra = [], array $replace = [], ?string $message = null)
    {
        parent::__construct($message ?? __('orderpick.'.$reason, $replace));
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'code' => $this->reason, ...$this->extra], $this->status);
    }
}
