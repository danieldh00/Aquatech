<?php

namespace App\Domains\WorkOrders;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A request on a work order that cannot be done (wrong status, changed in the meantime, unknown staff member, registration
 * closed). Rendered with its HTTP status, a machine code and a Dutch message.
 */
final class WorkOrderRefused extends RuntimeException
{
    private const array MESSAGES = [
        'not_found' => [404, 'Werkorder niet gevonden.'],
        'entry_not_found' => [404, 'Regel niet gevonden.'],
        'quote_not_found' => [404, 'Offerte niet gevonden.'],
        'no_plan' => [409, 'Aan deze werkorder hangt geen plan (meer).'],
        'no_quote' => [409, 'Aan deze werkorder hangt geen offerte (meer).'],
        'plan_failed' => [422, 'De zone-indeling kon niet uit het plan worden gehaald.'],
        'not_accepted' => [409, 'Een werkorder kan alleen worden gemaakt van een offerte met status Akkoord.'],
        'has_work_order' => [409, 'Van deze offerte is al een werkorder.'],
        'conflict' => [409, 'Deze werkorder is intussen door iemand anders gewijzigd.'],
        'invalid_assignee' => [422, 'Onbekende medewerker.'],
        'customer_not_found' => [422, 'Deze klant bestaat niet (meer).'],
        'locked' => [409, 'Deze werkorder is afgerond; vraag de planner of beheerder om de registratie aan te passen.'],
        'not_own' => [403, 'Je mag alleen je eigen regels wijzigen.'],
        'for_other' => [403, 'Je mag alleen voor jezelf boeken.'],
        'too_many' => [409, 'Maximum aantal regels op deze werkorder bereikt.'],
        'future' => [422, 'Boeken op een datum in de toekomst kan niet.'],
        'client_conflict' => [409, 'Deze regelsleutel is al in gebruik.'],
        'has_registrations' => [409, 'Deze werkorder heeft geboekte uren, materiaal, een factuur of is gereed: alleen de planner of beheerder kan hem verwijderen.'],
        'confirm_required' => [409, 'Deze werkorder heeft geboekte uren of materiaal. Typ het werkordernummer om te bevestigen.'],
        'already_invoiced' => [409, 'Deze werkorder heeft al een factuur.'],
        'nothing_to_invoice' => [409, 'Op deze werkorder is niets geboekt om te factureren.'],
        'stock_refused' => [409, 'De voorraad kon niet worden bijgewerkt.'],
        'public_url_missing' => [409, 'Vul eerst het openbare adres van de app in (Beheer > Instellingen).'],
        'not_planned' => [409, 'Plan eerst een datum in.'],
        'mail_not_configured' => [409, 'Er is geen mailserver ingesteld (Beheer > Koppelingen > Microsoft 365).'],
        'invalid_answer' => [422, 'Ongeldige invoer.'],
        'closed' => [409, 'Deze afspraak kan niet meer worden gewijzigd.'],
        'past' => [409, 'Deze afspraak ligt in het verleden.'],
        'answered' => [409, 'U heeft al gereageerd op deze afspraak.'],
        'link_unavailable' => [404, 'Deze afspraak is niet (meer) beschikbaar. Neem contact op met de afzender.'],
        'photo_not_found' => [404, 'Foto niet gevonden.'],
        'too_many_photos' => [409, 'Maximaal 100 foto\'s per werkorder.'],
        'invalid_photo' => [422, 'Alleen een JPEG-, PNG- of WebP-afbeelding tot 3 MB.'],
        'invalid_thumb' => [422, 'Ongeldige miniatuur.'],
    ];

    /**
     * @param  array<string, mixed>  $extra
     */
    public function __construct(public readonly string $reason, public readonly int $status, string $message, public readonly array $extra = [])
    {
        parent::__construct($message);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public static function because(string $reason, ?string $message = null, array $extra = []): self
    {
        [$status, $text] = self::MESSAGES[$reason] ?? [409, 'Dit kan niet.'];

        return new self($reason, $status, $message ?? $text, $extra);
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'code' => $this->reason, ...$this->extra], $this->status);
    }
}
