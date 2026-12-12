<?php

namespace App\Domains\ServiceRequests;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A request on a melding that cannot be done (closed, too many photos, already a work order). Rendered with its HTTP
 * status, a machine code and a Dutch message.
 */
final class ServiceRequestRefused extends RuntimeException
{
    private const array MESSAGES = [
        'not_found' => [404, 'Melding niet gevonden.'],
        'photo_not_found' => [404, 'Foto niet gevonden.'],
        'closed' => [409, 'Deze melding loopt niet meer.'],
        'too_many_photos' => [409, 'Maximaal '.ServiceRequests::MAX_PHOTOS.' foto\'s per melding.'],
        'invalid_photo' => [422, 'Alleen een JPEG-, PNG- of WebP-afbeelding tot 3 MB.'],
        'invalid_thumb' => [422, 'Ongeldige miniatuur.'],
        'has_work_order' => [409, 'Van deze melding is al een werkorder gemaakt.'],
        'withdrawn' => [409, 'Deze melding is ingetrokken of afgewezen.'],
        'invalid_installation' => [422, 'Onbekende installatie.'],
    ];

    public function __construct(public readonly string $reason, public readonly int $status, string $message)
    {
        parent::__construct($message);
    }

    public static function because(string $reason): self
    {
        [$status, $text] = self::MESSAGES[$reason] ?? [409, 'Dit kan niet.'];

        return new self($reason, $status, $text);
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'code' => $this->reason], $this->status);
    }
}
