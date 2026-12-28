<?php

namespace App\Domains\Invoices;

use App\Domains\Invoices\Pdf\InvoicePdf;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\PersonDataSource;
use App\Domains\Klanten\PersonData\PersonDataWarnings;
use App\Domains\Klanten\PersonData\PersonScrub;
use Illuminate\Database\Eloquent\Builder;

/**
 * The invoices of a customer under the AVG (Melding: TAK-0188). Final and paid invoices (and credit invoices) fall
 * under the fiscal retention duty of seven years: they are exported and kept as they are, with their debtor and the
 * addresses their reminders went to. Concept invoices are not part of the administration yet: their name, contact
 * data, recipient and free text are erased.
 */
final class InvoicePersonData implements PersonDataSource, PersonDataWarnings
{
    public function tables(): array
    {
        return ['invoices', 'invoice_reminders'];
    }

    public function sheets(Customer $customer): array
    {
        return [GuestInvoiceData::sheet('Facturen', $this->query($customer))];
    }

    public function blockers(Customer $customer): array
    {
        return [];
    }

    public function warnings(Customer $customer): array
    {
        $warnings = [];
        foreach ($this->query($customer)->where('status', Invoice::FINAL)->where('kind', Invoice::INVOICE)->whereNull('credited_at')
            ->select(['id', 'number', 'total_cents'])->orderBy('number')->get() as $invoice) {
            $open = OpenAmount::of($invoice);
            if ($open > 0) {
                $warnings[] = InvoiceText::get('erase_open_invoice', ['number' => (string) $invoice->number, 'amount' => InvoicePdf::money($open)]);
            }
        }

        return $warnings;
    }

    public function retainedDebtorIds(Customer $customer): array
    {
        return PersonScrub::strings($this->query($customer)->where('status', '!=', Invoice::DRAFT)->whereNotNull('debtor_id')->distinct()->pluck('debtor_id')->all());
    }

    public function anonymize(Customer $customer): array
    {
        return ['invoices' => GuestInvoiceData::scrubDrafts($this->query($customer)), 'kept_invoices' => $this->query($customer)->where('status', '!=', Invoice::DRAFT)->count()];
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
