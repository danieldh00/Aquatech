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
 * delivery address and signer of every quote are erased and its public link is revoked. Lines and amounts stay
 * (they hold no personal data and keep the sales figures right).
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
        foreach ($this->query($customer)->select(['id', 'number', 'status', 'quote_date', 'customer', 'customer_name', 'delivery_address', 'sent_to', 'total_cents', 'acceptance'])
            ->orderBy('quote_date')->limit(self::EXPORT_LIMIT)->get() as $quote) {
            $snapshot = $quote->customer;
            $acceptance = $quote->acceptance;
            $rows[] = [
                $quote->number, $quote->status, $quote->quote_date->toDateString(), $quote->customer_name,
                self::text($snapshot['email'] ?? null), self::text($snapshot['phone'] ?? null), self::text($snapshot['address'] ?? null),
                $quote->delivery_address, $quote->sent_to, $quote->total_cents / 100,
                self::text($acceptance['name'] ?? null), self::text($acceptance['at'] ?? null),
            ];
        }

        return [new PersonSheet('Offertes', ['Nummer', 'Status', 'Datum', 'Naam', 'E-mailadres', 'Telefoon', 'Adres', 'Afleveradres', 'Verzonden aan', 'Totaal (EUR)', 'Akkoord door', 'Akkoord op'], $rows)];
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
        $count = 0;
        foreach ($this->query($customer)->select(['id', 'customer', 'acceptance'])->get() as $quote) {
            $quote->forceFill([
                'customer' => PersonScrub::customer($quote->customer),
                'customer_name' => CustomerRecordSource::ANONYMOUS_NAME,
                'delivery_address' => null, 'sent_to' => null, 'send_error' => null,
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
