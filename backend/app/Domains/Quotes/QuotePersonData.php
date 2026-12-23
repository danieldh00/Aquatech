<?php

namespace App\Domains\Quotes;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\CustomerRecordSource;
use App\Domains\Klanten\PersonData\PersonDataSource;
use App\Domains\Klanten\PersonData\PersonScrub;
use App\Domains\Klanten\PersonData\PersonSheet;
use Illuminate\Database\Eloquent\Builder;

/**
 * The quotes of a customer under the AVG (Melding: TAK-0188): exported, and on erasure the name, contact data,
 * delivery address and signer of every quote are erased and its public link is revoked. The free text (titles, reference,
 * introduction, notes, also per line) names the customer too, so it goes as well (Melding: TAK-0394). Lines and amounts
 * stay: they keep the sales figures right.
 */
final class QuotePersonData implements PersonDataSource
{
    private const int EXPORT_LIMIT = 2000;

    public function tables(): array
    {
        return ['quotes'];
    }

    public function sheets(Customer $customer): array
    {
        $rows = [];
        $notes = [];
        foreach (QuoteLine::query()->whereIn('quote_id', $this->query($customer)->select('id'))->where('note', '!=', '')->orderBy('id')->limit(self::EXPORT_LIMIT)->get(['id', 'quote_id', 'note']) as $line) {
            $notes[$line->quote_id][] = (string) $line->note;
        }
        foreach ($this->query($customer)->select(['id', 'number', 'status', 'quote_date', 'customer', 'customer_name', 'delivery_address', 'sent_to', 'total_cents', 'acceptance', 'title', 'plan_title', 'reference', 'intro', 'internal_note', 'discount_note'])
            ->orderBy('quote_date')->limit(self::EXPORT_LIMIT)->get() as $quote) {
            $snapshot = $quote->customer;
            $acceptance = $quote->acceptance;
            $rows[] = [
                $quote->number, $quote->status, $quote->quote_date->toDateString(), $quote->customer_name,
                self::text($snapshot['email'] ?? null), self::text($snapshot['phone'] ?? null), self::text($snapshot['address'] ?? null),
                $quote->delivery_address, $quote->sent_to, $quote->total_cents / 100,
                self::text($acceptance['name'] ?? null), self::text($acceptance['at'] ?? null),
                $quote->title, $quote->plan_title, $quote->reference, $quote->intro, $quote->internal_note, $quote->discount_note, implode("\n", $notes[$quote->id] ?? []),
            ];
        }

        return [new PersonSheet('Offertes', ['Nummer', 'Status', 'Datum', 'Naam', 'E-mailadres', 'Telefoon', 'Adres', 'Afleveradres', 'Verzonden aan', 'Totaal (EUR)', 'Akkoord door', 'Akkoord op', 'Titel', 'Titel plan', 'Referentie', 'Inleiding', 'Interne notitie', 'Toelichting korting', 'Notities bij regels'], $rows)];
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
        QuoteLine::query()->whereIn('quote_id', $this->query($customer)->select('id'))->whereNotNull('note')->update(['note' => null]);
        $count = 0;
        foreach ($this->query($customer)->select(['id', 'customer', 'acceptance'])->get() as $quote) {
            $quote->forceFill([
                'customer' => PersonScrub::customer($quote->customer),
                'customer_name' => CustomerRecordSource::ANONYMOUS_NAME,
                'delivery_address' => null, 'sent_to' => null, 'send_error' => null,
                'title' => 'Offerte ('.mb_strtolower(CustomerRecordSource::ANONYMOUS_NAME).')', 'plan_title' => null, 'reference' => null,
                'intro' => null, 'internal_note' => null, 'discount_note' => null,
                'acceptance' => PersonScrub::acceptance($quote->acceptance),
                'share_hash' => null, 'share_token_sealed' => null,
            ])->save();
            $count++;
        }

        return ['quotes' => $count];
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
