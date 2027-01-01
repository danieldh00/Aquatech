<?php

namespace App\Domains\Website\Seo;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Why there is no suggestion; the message is for the user. */
final class AiFailed extends RuntimeException
{
    public function render(): JsonResponse
    {
        return new JsonResponse(['code' => 'no_suggestion', 'message' => $this->getMessage()], 422);
    }

    /** No error of the Hub: nothing for the Logboek. */
    public function report(): bool
    {
        return true;
    }
}
