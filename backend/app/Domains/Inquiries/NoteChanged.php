<?php

namespace App\Domains\Inquiries;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Somebody else changed the internal note of an aanvraag after this screen loaded it. */
final class NoteChanged extends RuntimeException
{
    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => 'Een collega heeft de notitie intussen gewijzigd. Kopieer je tekst, laad de aanvraag opnieuw en vul hem aan.', 'code' => 'note_changed'], 409);
    }
}
