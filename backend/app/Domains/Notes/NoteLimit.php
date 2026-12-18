<?php

namespace App\Domains\Notes;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A user has the maximum number of tasks and notes (Melding: TAK-0036); rendered as 409 `too_many_notes`.
 */
final class NoteLimit extends RuntimeException
{
    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'code' => 'too_many_notes'], 409);
    }
}
