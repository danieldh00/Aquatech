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
        'client_conflict' => [409, 'Deze regel hoort bij een andere werkorder.'],
        'has_registrations' => [409, 'Deze werkorder heeft geboekte uren, materiaal, een factuur of is gereed: alleen de planner of beheerder kan hem verwijderen.'],
        'already_invoiced' => [409, 'Deze werkorder heeft al een factuur.'],
        'stock_refused' => [409, 'De voorraad kon niet worden bijgewerkt.'],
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
