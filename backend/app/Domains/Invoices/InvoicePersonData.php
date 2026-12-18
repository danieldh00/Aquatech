<?php

namespace App\Domains\Invoices;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\CustomerRecordSource;
use App\Domains\Klanten\PersonData\PersonDataSource;
use App\Domains\Klanten\PersonData\PersonScrub;
use App\Domains\Klanten\PersonData\PersonSheet;
use Illuminate\Database\Eloquent\Builder;

/**
 * The invoices of a customer under the AVG (Melding: TAK-0188). Final and paid invoices (and credit invoices) fall
 * under the fiscal retention duty of seven years: they are exported and kept as they are, with their debtor and the
 * addresses their reminders went to. Concept invoices are not part of the administration yet: their name, contact
 * data and recipient are erased.
 */
final class InvoicePersonData implements PersonDataSource
{
    private const int EXPORT_LIMIT = 2000;

    public function tables(): array
    {
        return ['invoices', 'invoice_reminders'];
    }

    public function sheets(Customer $customer): array
    {
        $rows = [];
        foreach ($this->query($customer)->select(['id', 'number', 'status', 'kind', 'invoice_date', 'customer', 'customer_name', 'sent_to', 'total_cents'])
            ->orderBy('invoice_date')->limit(self::EXPORT_LIMIT)->get() as $invoice) {
            $snapshot = $invoice->customer;
            $rows[] = [
                $invoice->number, $invoice->status, $invoice->kind, $invoice->invoice_date->toDateString(), $invoice->customer_name,
                $snapshot['email'] ?? null, $snapshot['address'] ?? null, $invoice->sent_to, $invoice->total_cents / 100,
                $invoice->status === Invoice::DRAFT ? 'Nee' : 'Ja (bewaarplicht)',
            ];
        }

        return [new PersonSheet('Facturen', ['Nummer', 'Status', 'Soort', 'Datum', 'Naam', 'E-mailadres', 'Adres', 'Verzonden aan', 'Totaal (EUR)', 'Bewaard na wissen'], $rows)];
    }

    public function blockers(Customer $customer): array
    {
        return [];
    }

    public function retainedDebtorIds(Customer $customer): array
    {
        return PersonScrub::strings($this->query($customer)->where('status', '!=', Invoice::DRAFT)->whereNotNull('debtor_id')->distinct()->pluck('debtor_id')->all());
    }

    public function anonymize(Customer $customer): array
    {
        $count = 0;
        foreach ($this->query($customer)->where('status', Invoice::DRAFT)->select(['id', 'customer'])->get() as $invoice) {
            $invoice->forceFill([
                'customer' => PersonScrub::customer($invoice->customer),
                'customer_name' => CustomerRecordSource::ANONYMOUS_NAME, 'sent_to' => null, 'send_error' => null,
            ])->save();
            $count++;
        }

        return ['invoices' => $count, 'kept_invoices' => $this->query($customer)->where('status', '!=', Invoice::DRAFT)->count()];
    }

    /**
     * Every invoice of the customer.
     *
     * @return Builder<Invoice>
     */
    private function query(Customer $customer): Builder
    {
        return Invoice::query()->where('customer_id', $customer->id);
    }
}
