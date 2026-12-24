<?php

namespace App\Domains\Webshop\Content;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A change to the webshop content that cannot be done (invalid input, limit reached, nothing to publish). Rendered with
 * its HTTP status, a machine code (`error` as in the old app, `code` as every refusal the app reads) and a Dutch message.
 */
final class ContentRefused extends RuntimeException
{
    private const array MESSAGES = [
        'not_found' => [404, 'Niet gevonden.'],
        'no_draft' => [409, 'Er is geen concept om te publiceren.'],
        'changed_elsewhere' => [409, 'Iemand anders heeft dit intussen gewijzigd. Laad de pagina opnieuw om verder te gaan.'],
        'no_previous' => [409, 'Er is geen vorige versie.'],
        'too_many' => [409, "Er kunnen maximaal 300 pagina's zijn."],
        'too_many_images' => [409, 'Er kunnen maximaal 100 afbeeldingen zijn. Verwijder eerst een ongebruikte.'],
        'in_use' => [409, 'Deze afbeelding wordt nog gebruikt in een blok of pagina.'],
        'too_large' => [413, 'De afbeelding is te groot (maximaal 4 MB).'],
        'invalid_image' => [422, 'Alleen JPEG, PNG of WebP tot 8000 pixels.'],
        'invalid_slug' => [422, 'De naam in het adres bestaat uit 3 tot 60 kleine letters, cijfers en streepjes.'],
        'title_required' => [422, 'Geef de pagina een titel.'],
        'too_long' => [422, 'De pagina is te lang.'],
        'too_many_blocks' => [422, 'Een pagina kan maximaal 40 blokken hebben.'],
        'invalid_name' => [422, 'Elke categorie heeft een naam nodig.'],
        'tree_too_large' => [422, 'De menuboom heeft maximaal 600 categorieën.'],
    ];

    public function __construct(public readonly string $reason, public readonly int $status, string $message)
    {
        parent::__construct($message);
    }

    public static function because(string $reason, ?string $message = null): self
    {
        [$status, $text] = self::MESSAGES[$reason] ?? [409, 'Dit kan niet.'];

        return new self($reason, $status, $message ?? $text);
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'error' => $this->reason, 'code' => $this->reason], $this->status);
    }
}
