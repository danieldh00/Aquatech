<?php

namespace App\Domains\Webshop\Returns;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A return or refund that cannot be done as asked; a JSON answer with a code the shop or the app can act on.
 */
final class ReturnRefused extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public function __construct(public readonly int $status, public readonly string $reason, public readonly array $extra = [])
    {
        parent::__construct(__('retouren.'.$reason, array_map(strval(...), array_filter($extra, is_scalar(...)))));
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'code' => $this->reason, ...$this->extra], $this->status);
    }
}
