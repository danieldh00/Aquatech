<?php

namespace App\Domains\Invoices;

use App\Domains\Klanten\PersonData\CustomerRecordSource;
use App\Domains\Klanten\PersonData\GuestDataSource;
use App\Domains\Klanten\PersonData\PersonScrub;
use App\Domains\Klanten\PersonData\PersonSheet;
use App\Domains\WorkOrders\GuestWorkOrderData;
use Illuminate\Database\Eloquent\Builder;

/**
 * The invoices of a webshop guest without customer card under the AVG (Melding: TAK-0334), found by the e-mail address
 * in the customer snapshot of the invoice. As for customers (InvoicePersonData): final invoices and credit invoices are
 * exported and kept as they are (fiscal retention, seven years); draft invoices are anonymised.
 */
final class GuestInvoiceData implements GuestDataSource
{
    private const int EXPORT_LIMIT = 2000;

    public function __construct(private readonly GuestWorkOrderData $workOrders) {}

    public function sheets(string $email): array
    {
        return [self::sheet('Gastfacturen', $this->invoices($email))];
    }

    public function blockers(string $email): array
    {
        return [];
    }

    public function anonymize(string $email): array
    {
        return [
            'invoices' => self::scrubDrafts($this->invoices($email)),
            'kept_invoices' => $this->invoices($email)->where('status', '!=', Invoice::DRAFT)->count(),
        ];
    }

    /**
     * The invoices of the query as a sheet of the access export, for customers and guests alike.
     *
     * @param  Builder<Invoice>  $invoices
     */
    public static function sheet(string $name, Builder $invoices): PersonSheet
    {
        $rows = [];
        foreach ($invoices->select(['id', 'number', 'status', 'kind', 'invoice_date', 'customer', 'customer_name', 'sent_to', 'total_cents', 'reference', 'intro', 'notes', 'discount_note'])
            ->orderBy('invoice_date')->limit(self::EXPORT_LIMIT)->get() as $invoice) {
            $snapshot = $invoice->customer;
            $rows[] = [
                $invoice->number, $invoice->status, $invoice->kind, $invoice->invoice_date->toDateString(), $invoice->customer_name,
                $snapshot['email'] ?? null, $snapshot['address'] ?? null, $invoice->sent_to, $invoice->total_cents / 100,
                $invoice->reference, $invoice->intro, $invoice->notes, $invoice->discount_note,
                $invoice->status === Invoice::DRAFT ? 'Nee' : 'Ja (bewaarplicht)',
            ];
        }

        return new PersonSheet($name, ['Nummer', 'Status', 'Soort', 'Datum', 'Naam', 'E-mailadres', 'Adres', 'Verzonden aan', 'Totaal (EUR)', 'Referentie', 'Inleiding', 'Opmerkingen', 'Toelichting korting', 'Bewaard na wissen'], $rows);
    }

    /**
     * Anonymises the draft invoices of the query (name, contact data, recipient and the free text of the staff), for customers and
     * guests alike; final ones are never touched.
     *
     * @param  Builder<Invoice>  $invoices
     */
    public static function scrubDrafts(Builder $invoices): int
    {
        $count = 0;
        foreach ($invoices->where('status', Invoice::DRAFT)->select(['id', 'customer'])->get() as $invoice) {
            $invoice->forceFill([
                'customer' => PersonScrub::customer($invoice->customer),
                'customer_name' => CustomerRecordSource::ANONYMOUS_NAME, 'sent_to' => null, 'send_error' => null,
                'reference' => null, 'intro' => null, 'notes' => null, 'discount_note' => null,
            ])->save();
            $count++;
        }

        return $count;
    }

    /**
     * Invoices and credit notes of webshop orders, returns and work orders without customer card: with this e-mail address, or
     * made from a work order of this guest (the address on it can have been changed).
     *
     * @return Builder<Invoice>
     */
    private function invoices(string $email): Builder
    {
        return Invoice::query()->whereNull('customer_id')->where(fn (Builder $either): Builder => $either
            ->where(fn (Builder $query): Builder => $query->whereRaw("lower(customer->>'email') = ?", [$email])
                ->where(fn (Builder $source): Builder => $source->whereNotNull('web_order_id')->orWhereNotNull('web_return_id')->orWhereNotNull('work_order_id')))
            ->orWhereIn('work_order_id', $this->workOrders->query($email)->select('id')));
    }
}
