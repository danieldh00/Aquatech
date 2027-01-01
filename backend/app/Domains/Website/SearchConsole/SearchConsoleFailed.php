<?php

namespace App\Domains\Website\SearchConsole;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** The message is for the user. */
final class SearchConsoleFailed extends RuntimeException
{
    public function render(): JsonResponse
    {
        return new JsonResponse(['code' => 'no_search_console', 'message' => $this->getMessage()], 422);
    }

    /** No error of the Hub: nothing for the Logboek. */
    public function report(): bool
    {
        return true;
    }
}
