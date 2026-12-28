<?php

namespace App\Domains\Invoices\Pdf;

use App\Domains\Invoices\Http\InvoiceData;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\InvoiceText;
use App\Domains\Invoices\OpenAmount;
use App\Domains\Klanten\Debtor;
use App\Domains\Quotes\DocumentKind;
use App\Domains\Quotes\Quote;
use App\Domains\Settings\DocumentFrames;
use App\Domains\Settings\FramedDocument;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\WorkOrders\WorkOrder;
use App\Support\Pdf\PdfDocument;

/**
 * The PDF of an invoice or credit note in the house style (ADR 0050): the address block and invoice details, the
 * lines, the totals per VAT rate and the payment text. Header and footer (logo, colours, font, company details, page
 * numbers) come from the shared frame of Beheer > Documentopmaak (`DocumentFrames`).
 */
final class InvoicePdf
{
    private const string SOFT = '#EAF6F8';

    private const string MUTED = '#5b6675';

    private const string LINE = '#d0d6de';

    private const float LEFT = FramedDocument::MARGIN;

    private const float RIGHT = PdfDocument::A4_WIDTH - FramedDocument::MARGIN;

    private FramedDocument $frame;

    private PdfDocument $pdf;

    private float $top = 0;

    private float $bottom = 0;

    private string $primary = '';

    private string $accent = '';

    private string $green = '';

    /** @var array<string, string> */
    private array $company = [];

    /** The name on the bank account, for the payment QR. */
    private string $payee = '';

    private string $language = 'nl';

    public function __construct(private readonly InvoiceSettings $settings, private readonly DocumentFrames $frames) {}

    public static function fileName(Invoice $invoice): string
    {
        $kind = $invoice->isCredit() ? 'creditfactuur' : 'factuur';
        $number = $invoice->number ?? 'concept';

        return $kind.'-'.preg_replace('/[^0-9A-Za-z._-]/', '-', $number).'.pdf';
    }

    public function render(Invoice $invoice): string
    {
        $settings = $this->settings->get();
        $salesKind = DocumentKind::ofInvoice($invoice);
        $this->company = $this->settings->profile($salesKind);
        $this->payee = $this->settings->payee($salesKind);
        $this->language = $invoice->language === 'en' ? 'en' : 'nl';
        $credit = $invoice->isCredit();
        $kind = $this->t($credit ? 'credit' : 'invoice');
        $title = $kind.' '.($invoice->number ?? '('.$this->t('draft').')');
        $this->frame = $this->frames->make($title, $salesKind);
        $this->pdf = $this->frame->pdf;
        $this->primary = $this->frame->palette['navy'];
        $this->accent = $this->frame->palette['teal'];
        $this->green = $this->frame->palette['green'];
        $this->bottom = $this->frame->bottom();
        $this->newPage();

        // Address block and invoice details.
        $customer = $invoice->customer;
        $this->pdf->text($this->t('to'), self::LEFT, $this->top, 8, false, self::MUTED);
        $this->pdf->text((string) ($customer['name'] ?? ''), self::LEFT, $this->top + 12, 10.5, true);
        $recipient = [];
        if (($customer['contact'] ?? null) !== null) {
            $recipient[] = $this->t('attn').' '.$customer['contact'];
        }
        foreach (preg_split('/\r?\n/', (string) ($customer['address'] ?? '')) ?: [] as $addressLine) {
            if (trim($addressLine) !== '') {
                $recipient[] = trim($addressLine);
            }
        }
        $recipientTop = $this->top + 26;
        foreach (array_slice($recipient, 0, 6) as $recipientLine) {
            $this->pdf->text($recipientLine, self::LEFT, $recipientTop, 9.5);
            $recipientTop += 12.5;
        }
        $info = [[$this->t($credit ? 'credit_number' : 'number'), $invoice->number ?? $this->t('draft')], [$this->t('date'), $this->day($invoice->invoice_date->toDateString())]];
        if ($credit) {
            $original = $invoice->credit_of_id === null ? null : Invoice::query()->whereKey($invoice->credit_of_id)->value('number');
            $info[] = [$this->t('credit_of'), is_string($original) ? $original : ''];
        } else {
            $info[] = [$this->t('due'), $this->day($invoice->due_date->toDateString())];
        }
        $debtorNumber = $invoice->debtor_id === null ? null : Debtor::query()->whereKey($invoice->debtor_id)->value('number');
        if (is_scalar($debtorNumber) && (string) $debtorNumber !== '') {
            $info[] = [$this->t('debtor'), (string) $debtorNumber];
        }
        $workOrderNumber = $invoice->work_order_id === null ? null : WorkOrder::query()->whereKey($invoice->work_order_id)->value('number');
        if (is_string($workOrderNumber) && $workOrderNumber !== '') {
            $info[] = [$this->t('work_order'), $workOrderNumber];
        }
        // "Uw offerte: OF-…" on an invoice of a quote, its work order or a sales order made from it (TAK-0144).
        $quoteId = $invoice->quote_id ?? ($invoice->web_order_id === null ? null : WebOrder::query()->whereKey($invoice->web_order_id)->value('quote_id'));
        $quoteNumber = is_string($quoteId) ? Quote::query()->whereKey($quoteId)->value('number') : null;
        if (is_string($quoteNumber) && $quoteNumber !== '') {
            $info[] = [$this->t('your_quote'), $quoteNumber];
        }
        if ($invoice->reference !== null) {
            $info[] = [$this->t('about'), $invoice->reference];
        }
        if (($customer['vat_number'] ?? null) !== null) {
            $info[] = [$this->t('customer_vat'), (string) $customer['vat_number']];
        }
        $infoTop = $this->top;
        foreach ($info as [$label, $value]) {
            $this->pdf->text($label, 330, $infoTop, 9, false, self::MUTED);
            $valueLines = array_slice($this->pdf->wrap($value, self::RIGHT - 330 - 92, 9.5, true), 0, 2);
            foreach ($valueLines as $index => $valueLine) {
                $this->pdf->text($valueLine, 422, $infoTop + $index * 12, 9.5, true);
            }
            $infoTop += 13 + (count($valueLines) - 1) * 12;
        }
        $this->top = max($recipientTop, $infoTop) + 18;

        $this->pdf->text($title, self::LEFT, $this->top, 18, true, $credit ? $this->accent : $this->primary);
        $this->top += 30;
        if ($invoice->intro !== null) {
            $this->paragraph($invoice->intro);
        }

        $this->lines($invoice);
        $this->totals($invoice);

        $notes = array_filter([
            $invoice->vat_reverse_charge ? InvoiceText::get($this->language === 'en' ? 'reverse_note_en' : 'reverse_note', ['vat' => (string) ($customer['vat_number'] ?? '')]) : null,
            $invoice->notes,
        ]);
        foreach ($notes as $note) {
            $this->paragraph($note);
        }

        $payment = $this->paymentText($invoice, $settings);
        if ($payment !== '') {
            $payLines = $this->pdf->wrap($payment, self::RIGHT - self::LEFT - 24, 9.5);
            $height = count($payLines) * 13 + 14;
            if ($this->top + $height > $this->bottom) {
                $this->newPage();
            }
            $this->pdf->rect(self::LEFT, $this->top, self::RIGHT - self::LEFT, $height, self::SOFT);
            $this->pdf->rect(self::LEFT, $this->top, 3, $height, $this->green);
            foreach ($payLines as $index => $payLine) {
                $this->pdf->text($payLine, self::LEFT + 14, $this->top + 8 + $index * 13, 9.5);
            }
            $this->top += $height + 14;
            $this->epcQr($invoice);
        }
        if ($settings['footer'] !== '') {
            $this->paragraph($settings['footer'], 8, self::MUTED);
        }

        return $this->frame->output();
    }

    private static function hasPlan(Invoice $invoice): bool
    {
        return $invoice->quote_id !== null && Quote::query()->whereKey($invoice->quote_id)->whereNotNull('payment_method')->exists();
    }

    /**
     * The EPC-QR under the payment text of an additional invoice (paid by transfer, TAK-0041) and of the invoices of a quote
     * with payment moments (TAK-0402): scan and pay what is still open without typing the IBAN. Skipped when the company has no valid IBAN.
     */
    private function epcQr(Invoice $invoice): void
    {
        if (($invoice->web_order_change_id === null && ! self::hasPlan($invoice)) || $invoice->status === Invoice::PAID || $invoice->isCredit()) {
            return;
        }
        $payload = EpcQr::payload($this->payee, $this->company['iban'], $this->company['bic'], OpenAmount::of($invoice), $invoice->number ?? '');
        if ($payload === null) {
            return;
        }
        $matrix = EpcQr::matrix($payload);
        $module = 2.2;
        $size = (count($matrix) + 4) * $module;
        if ($this->top + $size + 14 > $this->bottom) {
            $this->newPage();
        }
        $this->pdf->rect(self::LEFT, $this->top, $size, $size, '#ffffff', self::LINE);
        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $this->pdf->rect(self::LEFT + ($x + 2) * $module, $this->top + ($y + 2) * $module, $module, $module, '#000000');
                }
            }
        }
        $this->pdf->text($this->t('scan_to_pay'), self::LEFT + $size + 10, $this->top + 8, 9, true);
        $this->pdf->text($this->t('scan_to_pay_hint'), self::LEFT + $size + 10, $this->top + 22, 8.5, false, self::MUTED);
        $this->top += $size + 14;
    }

    /**
     * @param  array{payment_text: string, payment_days: int}  $settings
     */
    private function paymentText(Invoice $invoice, array $settings): string
    {
        if ($invoice->status === Invoice::PAID) {
            return $this->t('paid').($invoice->paid_at !== null ? ' '.$this->t('paid_on').' '.$this->day($invoice->paid_at->setTimezone('Europe/Amsterdam')->toDateString()) : '').'.';
        }
        if ($invoice->isCredit()) {
            return '';
        }

        return InvoiceSettings::fill($this->language === 'en' ? InvoiceSettings::ENGLISH_PAYMENT_TEXT : $settings['payment_text'], [
            'dagen' => (string) ($invoice->payment_days ?? $settings['payment_days']),
            'iban' => $this->company['iban'] !== '' ? $this->company['iban'] : $this->t('our_account'),
            'nummer' => $invoice->number ?? '('.$this->t('draft').')',
            'vervaldatum' => $this->day($invoice->due_date->toDateString()),
        ]);
    }

    private function lines(Invoice $invoice): void
    {
        $this->tableHead();
        foreach ($invoice->lines as $line) {
            $description = $this->pdf->wrap($line->description.($line->code !== null ? ' ('.$line->code.')' : ''), 290, 9);
            $height = count($description) * 11.5 + 5;
            if ($this->top + $height > $this->bottom) {
                $this->newPage();
                $this->tableHead();
            }
            foreach ($description as $index => $descriptionLine) {
                $this->pdf->text($descriptionLine, self::LEFT + 4, $this->top + $index * 11.5, 9, $line->isHeading() && ! $line->isContents());
            }
            if ($line->isHeading()) {
                $this->top += $height;

                continue;
            }
            $this->pdf->text(str_replace('.', ',', InvoiceData::quantity($line->quantity_hundredths)), 352, $this->top, 9, align: 'right');
            $this->pdf->text((string) $line->unit, 358, $this->top, 9);
            $this->pdf->text($this->amount($line->unit_price_cents), 448, $this->top, 9, align: 'right');
            $this->pdf->text($invoice->vatRateOf($line).'%', 488, $this->top, 9, align: 'right');
            $this->pdf->text($this->amount($line->amount_cents), self::RIGHT - 4, $this->top, 9, align: 'right');
            $this->top += $height;
            $this->pdf->line(self::LEFT, $this->top - 3, self::RIGHT, $this->top - 3, self::LINE, 0.4);
        }
        $this->top += 8;
    }

    private function tableHead(): void
    {
        $this->pdf->rect(self::LEFT, $this->top, self::RIGHT - self::LEFT, 18, self::SOFT);
        $this->pdf->text($this->t('col_description'), self::LEFT + 4, $this->top + 5, 8.5, true, $this->primary);
        $this->pdf->text($this->t('col_qty'), 352, $this->top + 5, 8.5, true, $this->primary, 'right');
        $this->pdf->text($this->t('col_unit'), 358, $this->top + 5, 8.5, true, $this->primary);
        $this->pdf->text($this->t('col_price'), 448, $this->top + 5, 8.5, true, $this->primary, 'right');
        $this->pdf->text($this->t('col_vat'), 488, $this->top + 5, 8.5, true, $this->primary, 'right');
        $this->pdf->text($this->t('col_amount'), self::RIGHT - 4, $this->top + 5, 8.5, true, $this->primary, 'right');
        $this->top += 22;
    }

    private function totals(Invoice $invoice): void
    {
        $priceWord = $invoice->prices_incl ? $this->t('incl') : $this->t('excl');
        $rows = [[$this->t('subtotal').' ('.$priceWord.')', $this->amount($invoice->subtotal_cents)]];
        if ($invoice->discount_total_cents !== 0) {
            $label = $this->t('discount').($invoice->discount_type === 'pct' ? ' '.str_replace('.', ',', rtrim(rtrim(number_format($invoice->discount_bp / 100, 2, '.', ''), '0'), '.')).'%' : '');
            $rows[] = [$label.($invoice->discount_note !== null ? ' – '.$invoice->discount_note : ''), '- '.$this->amount($invoice->discount_total_cents)];
        }
        if ($invoice->prices_incl) {
            $rows[] = [$this->t('total_excl'), $this->amount($invoice->excl_cents)];
        }
        foreach ($invoice->vat_breakdown['vat'] ?? [] as $row) {
            $rows[] = [$this->t('vat_over', ['rate' => (string) $row['rate'], 'base' => $this->amount($row['excl_cents'])]), $this->amount($row['vat_cents'])];
        }
        if ($this->top + count($rows) * 14 + 30 > $this->bottom) {
            $this->newPage();
        }
        foreach ($rows as [$label, $amount]) {
            $this->pdf->text($label, 330, $this->top, 9.5);
            $this->pdf->text($amount, self::RIGHT - 4, $this->top, 9.5, align: 'right');
            $this->top += 14;
        }
        $this->pdf->line(330, $this->top, self::RIGHT, $this->top, $this->primary, 1.4);
        $this->top += 6;
        $this->pdf->text($this->t('total'), 330, $this->top, 11, true);
        $this->pdf->text($this->amount($invoice->total_cents), self::RIGHT - 4, $this->top, 11, true, align: 'right');
        $this->top += 28;
    }

    /** Starts a page with the shared header; the content continues below it. */
    private function newPage(): void
    {
        $this->top = $this->frame->newPage();
    }

    private function paragraph(string $text, float $size = 9.5, string $color = '#1d2733'): void
    {
        foreach ($this->pdf->wrap($text, self::RIGHT - self::LEFT, $size) as $line) {
            if ($this->top + $size * 1.4 > $this->bottom) {
                $this->newPage();
            }
            $this->pdf->text($line, self::LEFT, $this->top, $size, false, $color);
            $this->top += $size * 1.4;
        }
        $this->top += 6;
    }

    /**
     * An amount in the notation of the document language, as the old app wrote it: "€ -1.234,50" (nl) or
     * "-€1,234.50" (en).
     */
    public static function money(int $cents, string $language = 'nl'): string
    {
        $sign = $cents < 0 ? '-' : '';
        if ($language === 'en') {
            return $sign.'€'.number_format(abs($cents) / 100, 2, '.', ',');
        }

        return '€ '.$sign.number_format(abs($cents) / 100, 2, ',', '.');
    }

    /** A date in the notation of the document language, as the old app wrote it: "5-3-2026" (nl) or "05/03/2026" (en). */
    public static function date(string $isoDate, string $language = 'nl'): string
    {
        [$year, $month, $day] = array_map('intval', explode('-', substr($isoDate, 0, 10)));

        return $language === 'en' ? sprintf('%02d/%02d/%d', $day, $month, $year) : sprintf('%d-%d-%d', $day, $month, $year);
    }

    private function amount(int $cents): string
    {
        return self::money($cents, $this->language);
    }

    private function day(string $isoDate): string
    {
        return self::date($isoDate, $this->language);
    }

    /**
     * @param  array<string, string>  $values
     */
    private function t(string $key, array $values = []): string
    {
        $text = InvoicePdfText::get($this->language, $key);
        foreach ($values as $name => $value) {
            $text = str_replace(':'.$name, $value, $text);
        }

        return $text;
    }
}
