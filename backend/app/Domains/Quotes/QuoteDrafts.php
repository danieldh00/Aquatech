<?php

namespace App\Domains\Quotes;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Models\User;

/**
 * Concept quotes made by another domain, for now the AI connection (tool maak_concept_offerte, ADR 0070). This only
 * ever makes a concept: the employee checks and sends it in the app. The caller hands priced lines (prices from the
 * article list, never from the AI); numbering, totals and the default texts stay in QuoteBook.
 *
 * @phpstan-import-type DraftLine from QuoteBook
 */
final class QuoteDrafts
{
    public function __construct(private readonly QuoteBook $book, private readonly AuditLog $audit) {}

    /**
     * Makes the concept. With a customer the name, contact, address and contact details come from the customer card;
     * without one only what the conversation gave (no address).
     *
     * @param  array{name?: string, email?: string, phone?: string}  $loose
     * @param  list<DraftLine>  $lines
     * @param  array{plan_id?: string, plan_title?: string, internal_note?: string, kind?: string, installation?: array<string, mixed>}  $extra  link to a plan and a note for the employee
     *
     * @throws QuoteRefused
     */
    public function concept(?Customer $customer, array $loose, string $title, ?string $intro, array $lines, User $user, string $via, array $extra = []): Quote
    {
        $draft = [
            'customer_id' => $customer?->id,
            'title' => $title,
            'customer' => $customer === null
                ? ['name' => $loose['name'] ?? null, 'email' => $loose['email'] ?? null, 'phone' => $loose['phone'] ?? null]
                : [
                    'name' => $customer->company_name ?? $customer->name,
                    'contact' => $customer->company_name === null ? null : $customer->name,
                    'address' => $customer->address, 'email' => $customer->email, 'phone' => $customer->phone,
                ],
            'lines' => $lines,
            ...$extra,
        ];
        if ($intro !== null) {
            $draft['intro'] = $intro;
        }
        $quote = $this->book->create($draft, $user->id);
        $notes = count(array_filter($lines, static fn (array $line): bool => ($line['note'] ?? null) !== null));
        $this->audit->record('offerte_concept_via_ai', $user->id, ['quote' => $quote->id, 'number' => $quote->number, 'lines' => count($lines), 'notes' => $notes, 'via' => $via, ...(isset($extra['plan_id']) ? ['plan' => $extra['plan_id']] : [])]);

        return $quote;
    }
}
