<?php

namespace App\Domains\Website\Clarity;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** The message is for the user. */
final class ClarityFailed extends RuntimeException
{
    public function render(): JsonResponse
    {
        return new JsonResponse(['code' => 'no_clarity', 'message' => $this->getMessage()], 422);
    }

    /** No error of the Hub: nothing for the Logboek. */
    public function report(): bool
    {
        return true;
    }
}
