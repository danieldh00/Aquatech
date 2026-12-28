<?php

namespace App\Domains\Quotes;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\CustomerRecordSource;
use App\Domains\Klanten\PersonData\PersonDataSource;
use App\Domains\Klanten\PersonData\PersonScrub;
use App\Domains\Klanten\PersonData\PersonSheet;
use App\Domains\Quotes\Instalments\QuoteInstalment;
use Illuminate\Database\Eloquent\Builder;

/**
 * The quotes of a customer under the AVG (Melding: TAK-0188): exported, and on erasure the name, contact data,
 * delivery address and signer of every quote are erased and its public link is revoked. The free text (titles, reference,
 * introduction, notes, also per line, in the posts of an Installatie quote and at the payment moments) names the customer too, so it goes as well (Melding: TAK-0394, TAK-0447). Lines and amounts
 * stay: they keep the sales figures right.
 */
final class QuotePersonData implements PersonDataSource
{
    private const int EXPORT_LIMIT = 2000;

    /** The free text of a post; its parts have a `note` too. */
    private const array POST_TEXTS = ['situation_text', 'reason'];

    public function tables(): array
    {
        return ['quotes', 'quote_instalments'];
    }

    public function sheets(Customer $customer): array
    {
        $rows = [];
        $notes = [];
        foreach ($this->linesWithText($customer)->orderBy('quote_id')->orderBy('position')->limit(self::EXPORT_LIMIT)->get() as $line) {
            foreach ([(string) $line->note, ...self::postTexts($line->installation['post'] ?? null)] as $text) {
                if ($text !== '') {
                    $notes[$line->quote_id][] = $text;
                }
            }
        }
        foreach ($this->instalmentsWithText($customer)->orderBy('position')->limit(self::EXPORT_LIMIT)->get(['id', 'quote_id', 'description']) as $instalment) {
            $notes[$instalment->quote_id][] = (string) $instalment->description;
        }
        foreach ($this->query($customer)->select(['id', 'number', 'status', 'quote_date', 'customer', 'customer_name', 'delivery_address', 'sent_to', 'total_cents', 'acceptance', 'title', 'plan_title', 'reference', 'intro', 'internal_note', 'discount_note', 'installation'])
            ->orderBy('quote_date')->limit(self::EXPORT_LIMIT)->get() as $quote) {
            $snapshot = $quote->customer;
            $acceptance = $quote->acceptance;
            $rows[] = [
                $quote->number, $quote->status, $quote->quote_date->toDateString(), $quote->customer_name,
                self::text($snapshot['email'] ?? null), self::text($snapshot['phone'] ?? null), self::text($snapshot['address'] ?? null),
                $quote->delivery_address, $quote->sent_to, $quote->total_cents / 100,
                self::text($acceptance['name'] ?? null), self::text($acceptance['at'] ?? null),
                $quote->title, $quote->plan_title, $quote->reference, $quote->intro, $quote->internal_note, $quote->discount_note, implode("\n", [...$notes[$quote->id] ?? [], ...self::partNotes($quote->installation['unplaced'] ?? null)]),
            ];
        }

        return [new PersonSheet('Offertes', ['Nummer', 'Status', 'Datum', 'Naam', 'E-mailadres', 'Telefoon', 'Adres', 'Afleveradres', 'Verzonden aan', 'Totaal (EUR)', 'Akkoord door', 'Akkoord op', 'Titel', 'Titel plan', 'Referentie', 'Inleiding', 'Interne notitie', 'Toelichting korting', 'Notities bij regels en betaalmomenten'], $rows)];
    }

    public function blockers(Customer $customer): array
    {
        return [];
    }

    public function retainedDebtorIds(Customer $customer): array
    {
        return [];
    }

    public function anonymize(Customer $customer): array
    {
        foreach ($this->linesWithText($customer)->get() as $line) {
            $installation = $line->installation;
            if (is_array($installation['post'] ?? null)) {
                $installation['post'] = [...$installation['post'], ...array_fill_keys(self::POST_TEXTS, null), 'parts' => self::withoutNotes($installation['post']['parts'] ?? null)];
            }
            $line->forceFill(['note' => null, 'installation' => $installation])->save();
        }
        $this->instalmentsWithText($customer)->update(['description' => null, 'updated_at' => now()]);
        $count = 0;
        foreach ($this->query($customer)->select(['id', 'customer', 'acceptance', 'installation'])->get() as $quote) {
            $installation = $quote->installation;
            if (isset($installation['unplaced'])) {
                $installation['unplaced'] = self::withoutNotes($installation['unplaced']);
            }
            $quote->forceFill([
                'customer' => PersonScrub::customer($quote->customer),
                'customer_name' => CustomerRecordSource::ANONYMOUS_NAME,
                'delivery_address' => null, 'sent_to' => null, 'send_error' => null,
                'title' => 'Offerte ('.mb_strtolower(CustomerRecordSource::ANONYMOUS_NAME).')', 'plan_title' => null, 'reference' => null,
                'intro' => null, 'internal_note' => null, 'discount_note' => null,
                'acceptance' => PersonScrub::acceptance($quote->acceptance),
                'share_hash' => null, 'share_token_sealed' => null, 'installation' => $installation,
            ])->save();
            $count++;
        }

        return ['quotes' => $count];
    }

    /**
     * The lines that can hold free text: with a note, or a post of an Installatie quote.
     *
     * @return Builder<QuoteLine>
     */
    private function linesWithText(Customer $customer): Builder
    {
        return QuoteLine::query()->select(['id', 'quote_id', 'position', 'note', 'installation'])->whereIn('quote_id', $this->query($customer)->select('id'))
            ->where(static fn (Builder $query): Builder => $query->where('note', '!=', '')->orWhereNotNull('installation->post'));
    }

    /**
     * The payment moments with a description: free text of the staff (Melding: TAK-0531).
     *
     * @return Builder<QuoteInstalment>
     */
    private function instalmentsWithText(Customer $customer): Builder
    {
        return QuoteInstalment::query()->whereIn('quote_id', $this->query($customer)->select('id'))->where('description', '!=', '');
    }

    /**
     * @return list<string>
     */
    private static function postTexts(mixed $post): array
    {
        if (! is_array($post)) {
            return [];
        }

        return [...PersonScrub::strings(array_map(static fn (string $field): mixed => $post[$field] ?? null, self::POST_TEXTS)), ...self::partNotes($post['parts'] ?? null)];
    }

    /**
     * @return list<string>
     */
    private static function partNotes(mixed $parts): array
    {
        return is_array($parts) ? PersonScrub::strings(array_column($parts, 'note')) : [];
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function withoutNotes(mixed $parts): array
    {
        return is_array($parts) ? array_map(static fn (mixed $part): mixed => is_array($part) ? [...$part, 'note' => null] : $part, $parts) : [];
    }

    /**
     * Every quote of the customer, also archived and deleted ones.
     *
     * @return Builder<Quote>
     */
    private function query(Customer $customer): Builder
    {
        return Quote::query()->where('customer_id', $customer->id);
    }

    private static function text(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }
}
