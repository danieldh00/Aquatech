<?php

namespace App\Domains\Invoices;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\Payments\InvoicePayments;
use App\Domains\Invoices\Pdf\InvoicePdf;
use App\Domains\Mail\MailAccount;
use App\Domains\Quotes\DocumentKind;
use App\Domains\Quotes\Instalments\InstalmentTexts;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

/**
 * Mails an invoice to the customer: the subject and text come from the invoice settings with the placeholders filled
 * in ({soort}, {nummer}, {klant}, {bedrag}, {datum}, {betaling}, {betaallink}, {bedrijf}). When the invoice can be
 * paid online, the personal pay link goes under {betaling} (ADR 0053); an own text can place {betaallink} itself.
 */
final class InvoiceSender
{
    public const string PAY_ONLINE = 'U kunt deze factuur ook direct online betalen: {link}';

    public const string PAY_ONLINE_EN = 'You can also pay this invoice online right away: {link}';

    /** The configured subject and text are Dutch; an English document gets these, as in the old app. */
    public const string SUBJECT_EN = '{soort} {nummer} from {bedrijf}';

    public const string MAIL_EN = "Dear {klant},\n\nPlease find attached {soort_klein} {nummer} dated {datum} for {bedrag} incl. VAT.\n\n{betaling}\n\nKind regards,\n{bedrijf}";

    /** {betaling} of a credit note and of a paid invoice (old DocText mail.creditSettled / mail.alreadyPaid). */
    private const array SETTLED = ['nl' => 'Het bedrag verrekenen wij met u.', 'en' => 'We will settle the amount with you.'];

    /** {betaling} when nothing is left to pay: credited in full, or covered by the deposit. */
    private const array NOTHING_LEFT = ['nl' => 'Voor deze factuur hoeft u niets meer te betalen.', 'en' => 'Nothing is left to pay for this invoice.'];

    /** Before {betaling} when part of the invoice was credited. */
    private const array PARTLY_CREDITED = ['nl' => 'Van deze factuur is {gecrediteerd} gecrediteerd. U hoeft nog {open} te betalen.', 'en' => '{gecrediteerd} of this invoice has been credited. The amount left to pay is {open}.'];

    private const array ALREADY_PAID = ['nl' => 'Deze factuur is al voldaan, dank u wel.', 'en' => 'This invoice has already been paid, thank you.'];

    public function __construct(private readonly InvoiceSettings $settings, private readonly AuditLog $audit, private readonly InvoicePayments $payments, private readonly MailAccount $mail, private readonly InstalmentTexts $instalments) {}

    /** Whether a mail server is set up; without one a queued mail never leaves. */
    public function canSend(): bool
    {
        return $this->mail->credentials()->complete();
    }

    /**
     * The mail as the screen shows it before sending. The invoice of an instalment has the text of a payment request.
     *
     * @return array{to: string, subject: string, text: string}
     */
    public function draft(Invoice $invoice): array
    {
        $mail = InvoiceSettings::mail($this->settings->get(), DocumentKind::ofInvoice($invoice));
        $values = $this->values($invoice);
        $english = $invoice->language === 'en';
        $to = (string) ($invoice->customer['email'] ?? '');
        $open = OpenAmount::of($invoice);
        $request = $this->instalments->mail(InstalmentTexts::REQUEST, $invoice, $open, [...$values, 'bedrag' => self::amount($open, $english ? 'en' : 'nl')]);
        if ($request !== null) {
            return ['to' => $to, ...$request];
        }

        return [
            'to' => $to,
            'subject' => InvoiceSettings::fill($english ? self::SUBJECT_EN : $mail['subject'], $values),
            'text' => trim((string) preg_replace("/\n{3,}/", "\n\n", InvoiceSettings::fill($english ? self::MAIL_EN : $mail['text'], $values))),
        ];
    }

    /**
     * The placeholders of an invoice mail; payment reminders add {dagen_te_laat}, {vervaldatum} and {iban}.
     *
     * @return array<string, string>
     */
    public function values(Invoice $invoice): array
    {
        $settings = $this->settings->get();
        $profile = $this->settings->profile(DocumentKind::ofInvoice($invoice));
        $language = $invoice->language === 'en' ? 'en' : 'nl';
        $english = $language === 'en';
        $kind = $invoice->isCredit() ? ($english ? 'Credit note' : 'Creditfactuur') : ($english ? 'Invoice' : 'Factuur');
        $dueDate = InvoicePdf::date($invoice->due_date->toDateString(), $language);
        $link = '';
        $open = OpenAmount::of($invoice);
        if ($invoice->isCredit()) {
            $payment = self::SETTLED[$language];
        } elseif ($invoice->status === Invoice::PAID) {
            $payment = self::ALREADY_PAID[$language];
        } elseif ($open === 0) {
            $payment = self::NOTHING_LEFT[$language];
        } else {
            $payment = InvoiceSettings::fill($english ? InvoiceSettings::ENGLISH_PAYMENT_TEXT : $settings['payment_text'], [
                'dagen' => (string) ($invoice->payment_days ?? $settings['payment_days']),
                'iban' => $profile['iban'] !== '' ? $profile['iban'] : 'onze rekening',
                'nummer' => $invoice->number ?? '(volgt)',
                'vervaldatum' => $dueDate,
            ]);
            if ($open < $invoice->total_cents) {
                $payment = trim(strtr(self::PARTLY_CREDITED[$language], ['{gecrediteerd}' => self::amount($invoice->total_cents - $open, $language), '{open}' => self::amount($open, $language)])."\n\n".$payment);
            }
            // An additional invoice of a changed paid order is paid by transfer (EPC-QR on the PDF); a payment link only
            // from the amount in the settings (TAK-0041).
            $threshold = $settings['supplement_pay_link_from_cents'];
            if ($invoice->status === Invoice::FINAL && ($invoice->web_order_change_id === null || ($threshold !== null && $open >= $threshold))) {
                $link = (string) $this->payments->linkFor($invoice);
            }
            if ($link !== '') {
                $payment = trim($payment."\n\n".str_replace('{link}', $link, $english ? self::PAY_ONLINE_EN : self::PAY_ONLINE));
            }
        }
        $contact = trim((string) ($invoice->customer['contact'] ?? ''));
        $name = trim((string) ($invoice->customer['name'] ?? ''));

        // Same values as the old app (invoice-mail.js valuesOf): "factuur F2026-0001", dates and amounts in the
        // notation of the document language, "klant" when the customer has no name.
        return [
            'soort' => $kind,
            'soort_klein' => mb_strtolower($kind),
            'nummer' => $invoice->number ?? '('.($english ? 'draft' : 'concept').')',
            'klant' => $contact !== '' ? $contact : ($name !== '' ? $name : ($english ? 'customer' : 'klant')),
            'bedrag' => self::amount($invoice->total_cents, $language),
            'datum' => InvoicePdf::date($invoice->invoice_date->toDateString(), $language),
            'vervaldatum' => $dueDate,
            'iban' => $profile['iban'],
            'betaling' => $payment,
            'betaallink' => $link,
            'bedrijf' => $profile['company_name'],
        ];
    }

    /**
     * An amount in a mail, with a non-breaking space after the euro sign as the old app (Intl) wrote it, so it never wraps there.
     *
     * @param  'nl'|'en'  $language
     */
    public static function amount(int $cents, string $language): string
    {
        return str_replace('€ ', "€\u{00A0}", InvoicePdf::money($cents, $language));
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
        if (! $this->canSend()) {
            throw InvoiceRefused::text('mail_not_configured');
        }
        $draft = $this->draft($invoice);
        Mail::to($to)->queue((new InvoiceMail($invoice->id, $subject ?? $draft['subject'], $text ?? $draft['text'], $invoice->sent_at?->getTimestamp(), $invoice->sent_at === null ? null : $invoice->sent_to))->forKind(DocumentKind::ofInvoice($invoice)));
        $invoice->forceFill(['sent_at' => CarbonImmutable::now(), 'sent_to' => $to, 'send_error' => null])->save();
        $this->audit->record('factuur_verstuurd', $actor?->id, ['invoice' => $invoice->id, 'number' => (string) $invoice->number]);

        return $invoice;
    }

    /** After finalising: mail right away when the setting is on and the customer has an address. */
    public function autoSend(Invoice $invoice, ?User $actor): void
    {
        $to = (string) ($invoice->customer['email'] ?? '');
        if (! $this->settings->get()['auto_send'] || $to === '' || $invoice->isDraft() || ! $this->canSend()) {
            return;
        }
        $this->send($invoice, $to, null, null, $actor);
    }
}
