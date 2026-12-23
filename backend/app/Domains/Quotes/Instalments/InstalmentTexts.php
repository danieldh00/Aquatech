<?php

namespace App\Domains\Quotes\Instalments;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\Pdf\EpcQr;
use App\Domains\Mail\MailTemplate;
use App\Domains\Mail\MailTexts;
use App\Domains\Quotes\DocumentKind;
use App\Domains\Quotes\Quote;

/**
 * The mails around an instalment (ADR 0176): the payment request that goes with its invoice and the reminder when it is
 * not paid. The Dutch texts are editable per kind of quote (Beheer > Mail-opmaak); an English quote gets the built-in ones.
 */
final class InstalmentTexts
{
    public const string REQUEST = 'instalment_request';

    public const string REMINDER = 'instalment_reminder';

    public const array TEXTS = [
        self::REQUEST => [
            'nl' => [
                'subject' => 'Betaalverzoek {termijn}, offerte {nummer}',
                'body' => "Beste {klant},\n\nHierbij ontvangt u factuur {factuur} voor {termijn} van offerte {nummer}. Het bedrag is {bedrag} incl. btw en de vervaldatum is {vervaldatum}.\n\n{betaalwijze}\n\nDe factuur zit als PDF in de bijlage. Heeft u vragen, neem dan gerust contact met ons op.\n\nMet vriendelijke groet,\n{bedrijf}",
            ],
            'en' => [
                'subject' => 'Payment request {termijn}, quotation {nummer}',
                'body' => "Dear {klant},\n\nPlease find attached invoice {factuur} for {termijn} of quotation {nummer}. The amount is {bedrag} incl. VAT and the due date is {vervaldatum}.\n\n{betaalwijze}\n\nIf you have any questions, please do not hesitate to contact us.\n\nKind regards,\n{bedrijf}",
            ],
        ],
        self::REMINDER => [
            'nl' => [
                'subject' => 'Herinnering: {termijn} van offerte {nummer} staat nog open',
                'body' => "Beste {klant},\n\nVolgens onze administratie hebben wij voor {termijn} van offerte {nummer} nog geen betaling ontvangen. Het gaat om factuur {factuur} van {bedrag}, met vervaldatum {vervaldatum}.\n\n{betaalwijze}\n\nDe factuur zit nogmaals als PDF in de bijlage. Heeft u al betaald? Dan kunt u deze mail als niet verzonden beschouwen.\n\nMet vriendelijke groet,\n{bedrijf}",
            ],
            'en' => [
                'subject' => 'Reminder: {termijn} of quotation {nummer} is still unpaid',
                'body' => "Dear {klant},\n\nAccording to our records we have not yet received payment for {termijn} of quotation {nummer}. It concerns invoice {factuur} of {bedrag}, due on {vervaldatum}.\n\n{betaalwijze}\n\nThe invoice is attached again as a PDF. If you have already paid, please disregard this email.\n\nKind regards,\n{bedrijf}",
            ],
        ],
    ];

    private const array TRANSFER = [
        'nl' => 'Maak {bedrag} over naar {iban} ten name van {naam}, onder vermelding van {factuur}.',
        'en' => 'Please transfer {bedrag} to {iban} in the name of {naam}, quoting {factuur}.',
    ];

    private const array QR = ['nl' => ' U kunt ook de QR-code op de factuur scannen met de app van uw bank.', 'en' => ' You can also scan the QR code on the invoice with your banking app.'];

    private const array ONLINE = ['nl' => 'Betaal {bedrag} direct online via: {link}', 'en' => 'Pay {bedrag} online right away: {link}'];

    public function __construct(private readonly InvoiceSettings $settings) {}

    /**
     * The mail of an invoice that asks an instalment; null for any other invoice, so that one keeps the text of Facturen.
     *
     * @param  array<string, string>  $values  InvoiceSender::values(), with the amount to ask in `bedrag`
     * @return array{subject: string, text: string}|null
     */
    public function mail(string $key, Invoice $invoice, int $cents, array $values): ?array
    {
        if ($invoice->isCredit() || $invoice->status === Invoice::PAID || $cents <= 0) {
            return null;
        }
        $row = InstalmentPlans::rowsOf([$invoice])[$invoice->id] ?? null;
        // The invoice of a sales order says what was delivered; it keeps its own text.
        if ($row === null || ($key === self::REQUEST && $invoice->quote_id === null)) {
            return null;
        }
        $quote = Quote::query()->select(['id', 'number', 'payment_method'])->whereKey($row->quote_id)->first();
        if ($quote === null) {
            return null;
        }
        $kind = DocumentKind::ofInvoice($invoice);
        $language = $invoice->language === 'en' ? 'en' : 'nl';
        $text = $language === 'en' ? self::TEXTS[$key]['en'] : MailTexts::resolveForKind($key, $kind, self::TEXTS[$key]['nl']);
        $count = QuoteInstalment::query()->where('quote_id', $row->quote_id)->count();
        $filled = [
            'klant' => $values['klant'], 'nummer' => $quote->number, 'factuur' => $values['nummer'], 'bedrag' => $values['bedrag'], 'vervaldatum' => $values['vervaldatum'],
            'termijn' => ($language === 'en' ? "instalment {$row->position} of {$count}" : "termijn {$row->position} van {$count}").($row->description === null ? '' : ' ('.$row->description.')'),
            'betaalwijze' => $this->payment($quote, $kind, $language, $cents, $values, $invoice->quote_id !== null && $cents === $invoice->total_cents), 'bedrijf' => $values['bedrijf'],
        ];

        return ['subject' => MailTemplate::subject($text['subject'], $filled), 'text' => implode("\n\n", MailTemplate::paragraphs($text['body'], $filled))];
    }

    /**
     * How to pay, by the method of the quote. Without a payment link an online quote falls back to the bank transfer.
     *
     * @param  'nl'|'en'  $language
     * @param  array<string, string>  $values
     * @param  bool  $qr  the PDF of this invoice has a QR code (InvoicePdf::epcQr) and it asks this same amount
     */
    private function payment(Quote $quote, string $kind, string $language, int $cents, array $values, bool $qr): string
    {
        $parts = [];
        if ($quote->payment_method === PaymentSchedules::ONLINE && $values['betaallink'] !== '') {
            $parts[] = strtr(self::ONLINE[$language], ['{bedrag}' => $values['bedrag'], '{link}' => $values['betaallink']]);
        } elseif ($values['iban'] !== '') {
            $payee = $this->settings->payee($kind);
            $parts[] = strtr(self::TRANSFER[$language], ['{bedrag}' => $values['bedrag'], '{iban}' => $values['iban'], '{naam}' => $payee, '{factuur}' => $values['nummer']])
                .(! $qr || EpcQr::payload($payee, $values['iban'], '', $cents, $values['nummer']) === null ? '' : self::QR[$language]);
        }

        return implode("\n\n", $parts);
    }
}
