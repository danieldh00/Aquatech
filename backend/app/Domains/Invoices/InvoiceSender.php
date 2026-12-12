<?php

namespace App\Domains\Invoices;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\Pdf\InvoicePdf;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

/**
 * Mails an invoice to the customer: the subject and text come from the invoice settings with the placeholders filled
 * in ({soort}, {nummer}, {klant}, {bedrag}, {datum}, {betaling}, {bedrijf}).
 */
final class InvoiceSender
{
    public function __construct(private readonly InvoiceSettings $settings, private readonly AuditLog $audit) {}

    /**
     * The mail as the screen shows it before sending.
     *
     * @return array{to: string, subject: string, text: string}
     */
    public function draft(Invoice $invoice): array
    {
        $settings = $this->settings->get();
        $profile = $this->settings->profile();
        $english = $invoice->language === 'en';
        $kind = $invoice->isCredit() ? ($english ? 'Credit note' : 'Creditfactuur') : ($english ? 'Invoice' : 'Factuur');
        $payment = '';
        if (! $invoice->isCredit() && $invoice->status === Invoice::FINAL) {
            $payment = InvoiceSettings::fill($english ? InvoiceSettings::ENGLISH_PAYMENT_TEXT : $settings['payment_text'], [
                'dagen' => (string) ($invoice->payment_days ?? $settings['payment_days']),
                'iban' => $profile['iban'] !== '' ? $profile['iban'] : 'onze rekening',
                'nummer' => (string) $invoice->number,
                'vervaldatum' => $invoice->due_date->format('d-m-Y'),
            ]);
        }
        $values = [
            'soort' => $kind,
            'soort_klein' => mb_strtolower($english ? $kind : 'de '.$kind),
            'nummer' => (string) $invoice->number,
            'klant' => (string) ($invoice->customer['contact'] ?? $invoice->customer['name'] ?? ''),
            'bedrag' => InvoicePdf::money($invoice->total_cents),
            'datum' => $invoice->invoice_date->format('d-m-Y'),
            'betaling' => $payment,
            'bedrijf' => $profile['company_name'],
        ];

        return [
            'to' => (string) ($invoice->customer['email'] ?? ''),
            'subject' => InvoiceSettings::fill($settings['mail_subject'], $values),
            'text' => trim((string) preg_replace("/\n{3,}/", "\n\n", InvoiceSettings::fill($settings['mail_text'], $values))),
        ];
    }

    /**
     * Queues the mail and remembers to whom and when.
     *
     * @throws InvoiceRefused
     */
    public function send(Invoice $invoice, string $to, ?string $subject, ?string $text, ?User $actor): Invoice
    {
        if ($invoice->isDraft()) {
            throw InvoiceRefused::text('draft_first');
        }
        $draft = $this->draft($invoice);
        Mail::to($to)->queue(new InvoiceMail($invoice->id, $subject ?? $draft['subject'], $text ?? $draft['text']));
        $invoice->forceFill(['sent_at' => CarbonImmutable::now(), 'sent_to' => $to, 'send_error' => null])->save();
        $this->audit->record('factuur_verstuurd', $actor?->id, ['invoice' => $invoice->id, 'number' => (string) $invoice->number]);

        return $invoice;
    }

    /** After finalising: mail right away when the setting is on and the customer has an address. */
    public function autoSend(Invoice $invoice, ?User $actor): void
    {
        $to = (string) ($invoice->customer['email'] ?? '');
        if (! $this->settings->get()['auto_send'] || $to === '' || $invoice->isDraft()) {
            return;
        }
        $this->send($invoice, $to, null, null, $actor);
    }
}
