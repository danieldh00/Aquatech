<?php

namespace App\Domains\Invoices\Pdf;

use App\Domains\Invoices\Http\InvoiceData;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\InvoiceText;
use App\Domains\Settings\DocumentLayout;
use App\Support\Pdf\PdfDocument;

/**
 * The PDF of an invoice or credit note in the house style (ADR 0050): a coloured band with logo or company name, the
 * address block and invoice details, the lines, the totals per VAT rate and the payment text, a footer with the
 * company details on every page. Colours, font and logo follow Beheer > Documentopmaak.
 */
final class InvoicePdf
{
    private const string NAVY = '#1B3768';

    private const string TEAL = '#37BAC8';

    private const string GREEN = '#1A9F5B';

    private const string SOFT = '#EAF6F8';

    private const string MUTED = '#5b6675';

    private const string LINE = '#d0d6de';

    private const float LEFT = 42;

    private const float RIGHT = PdfDocument::A4_WIDTH - 42;

    private const float BOTTOM = PdfDocument::A4_HEIGHT - 64;

    private PdfDocument $pdf;

    private float $top = 0;

    private string $primary = self::NAVY;

    private string $accent = self::TEAL;

    /** @var array<string, bool|int|string> */
    private array $layout = [];

    /** @var array<string, string> */
    private array $company = [];

    private string $language = 'nl';

    public function __construct(private readonly InvoiceSettings $settings, private readonly DocumentLayout $documentLayout) {}

    public static function fileName(Invoice $invoice): string
    {
        $kind = $invoice->isCredit() ? 'creditfactuur' : 'factuur';
        $number = $invoice->number ?? 'concept';

        return $kind.'-'.preg_replace('/[^0-9A-Za-z._-]/', '-', $number).'.pdf';
    }

    public function render(Invoice $invoice): string
    {
        $settings = $this->settings->get();
        $this->company = $this->settings->profile();
        $this->layout = $this->documentLayout->get();
        $this->primary = self::color($this->layout['headerColor'] ?? '', self::NAVY);
        $this->accent = self::color($this->layout['accentColor'] ?? '', self::TEAL);
        $this->language = $invoice->language === 'en' ? 'en' : 'nl';
        $credit = $invoice->isCredit();
        $kind = $this->t($credit ? 'credit' : 'invoice');
        $title = $kind.' '.($invoice->number ?? '('.$this->t('draft').')');
        $this->pdf = new PdfDocument($title, $this->company['company_name'], (string) ($this->layout['font'] ?? 'sans'));

        $this->header($title, true);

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
            if ($this->top + $height > self::BOTTOM) {
                $this->header($title, false);
            }
            $this->pdf->rect(self::LEFT, $this->top, self::RIGHT - self::LEFT, $height, self::SOFT);
            $this->pdf->rect(self::LEFT, $this->top, 3, $height, self::GREEN);
            foreach ($payLines as $index => $payLine) {
                $this->pdf->text($payLine, self::LEFT + 14, $this->top + 8 + $index * 13, 9.5);
            }
            $this->top += $height + 14;
        }
        if ($settings['footer'] !== '') {
            $this->paragraph($settings['footer'], 8, self::MUTED);
        }

        $this->footers();

        return $this->pdf->output();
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
            if ($this->top + $height > self::BOTTOM) {
                $this->header('', false);
                $this->tableHead();
            }
            foreach ($description as $index => $descriptionLine) {
                $this->pdf->text($descriptionLine, self::LEFT + 4, $this->top + $index * 11.5, 9);
            }
            $this->pdf->text(str_replace('.', ',', InvoiceData::quantity($line->quantity_hundredths)), 352, $this->top, 9, align: 'right');
            $this->pdf->text((string) $line->unit, 358, $this->top, 9);
            $this->pdf->text(self::money($line->unit_price_cents), 448, $this->top, 9, align: 'right');
            $this->pdf->text($line->vat_rate.'%', 488, $this->top, 9, align: 'right');
            $this->pdf->text(self::money($line->amount_cents), self::RIGHT - 4, $this->top, 9, align: 'right');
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
        $rows = [[$this->t('subtotal').' ('.$priceWord.')', self::money($invoice->subtotal_cents)]];
        if ($invoice->discount_total_cents !== 0) {
            $label = $this->t('discount').($invoice->discount_type === 'pct' ? ' '.str_replace('.', ',', rtrim(rtrim(number_format($invoice->discount_bp / 100, 2, '.', ''), '0'), '.')).'%' : '');
            $rows[] = [$label.($invoice->discount_note !== null ? ' – '.$invoice->discount_note : ''), '- '.self::money($invoice->discount_total_cents)];
        }
        if ($invoice->prices_incl) {
            $rows[] = [$this->t('total_excl'), self::money($invoice->excl_cents)];
        }
        foreach ($invoice->vat_breakdown['vat'] ?? [] as $row) {
            $rows[] = [$this->t('vat_over', ['rate' => (string) $row['rate'], 'base' => self::money($row['excl_cents'])]), self::money($row['vat_cents'])];
        }
        if ($this->top + count($rows) * 14 + 30 > self::BOTTOM) {
            $this->header('', false);
        }
        foreach ($rows as [$label, $amount]) {
            $this->pdf->text($label, 330, $this->top, 9.5);
            $this->pdf->text($amount, self::RIGHT - 4, $this->top, 9.5, align: 'right');
            $this->top += 14;
        }
        $this->pdf->line(330, $this->top, self::RIGHT, $this->top, $this->primary, 1.4);
        $this->top += 6;
        $this->pdf->text($this->t('total'), 330, $this->top, 11, true);
        $this->pdf->text(self::money($invoice->total_cents), self::RIGHT - 4, $this->top, 11, true, align: 'right');
        $this->top += 28;
    }

    private function header(string $title, bool $first): void
    {
        $this->pdf->addPage();
        $band = ($this->layout['headerStyle'] ?? 'band') === 'band';
        $height = $first ? 78 : 44;
        if ($band) {
            $this->pdf->rect(0, 0, PdfDocument::A4_WIDTH, $height, $this->primary);
        } else {
            $this->pdf->line(self::LEFT, $height, self::RIGHT, $height, $this->primary, 1.4);
        }
        $textColor = $band ? '#ffffff' : $this->primary;
        $logo = $this->logo();
        $logoHeight = $first ? min(60, max(20, (int) ($this->layout['logoHeight'] ?? 40))) : 24;
        $right = ($this->layout['logoPosition'] ?? 'left') === 'right';
        $drawn = false;
        if ($logo !== null) {
            $width = $logoHeight * $logo['ratio'];
            $drawn = $this->pdf->image($logo['png'], $right ? self::RIGHT - $width : self::LEFT, ($height - $logoHeight) / 2, $width, $logoHeight);
        }
        if (! $drawn && ($this->layout['logoMode'] ?? 'default') !== 'none') {
            $this->pdf->text($this->company['company_name'] !== '' ? $this->company['company_name'] : 'AquaTech Service', $right ? self::RIGHT : self::LEFT, $height / 2 - 9, $first ? 16 : 12, true, $textColor, $right ? 'right' : 'left');
        }
        if ($first && ($this->layout['showCompanyInHeader'] ?? true) === true) {
            $details = array_values(array_filter([...preg_split('/\r?\n/', $this->company['address']) ?: [], $this->company['phone'], $this->company['email'], $this->company['website']], static fn (string $detail): bool => trim($detail) !== ''));
            $x = $right ? self::LEFT : self::RIGHT;
            foreach (array_slice($details, 0, 5) as $index => $detail) {
                $this->pdf->text($detail, $x, 14 + $index * 10.5, 8, false, $textColor, $right ? 'left' : 'right');
            }
        }
        if (! $first && $title !== '') {
            $this->pdf->text($title.' ('.$this->t('continued').')', $right ? self::LEFT : self::RIGHT, $height / 2 - 5, 9, false, $textColor, $right ? 'left' : 'right');
        }
        $this->top = $height + 24;
    }

    private function footers(): void
    {
        $count = $this->pdf->pageCount();
        $companyLine = implode(' · ', array_filter([
            ($this->layout['footerCompanyInfo'] ?? true) === true ? $this->company['company_name'] : '',
            ($this->layout['footerCompanyInfo'] ?? true) === true && $this->company['kvk'] !== '' ? 'KvK '.$this->company['kvk'] : '',
            ($this->layout['footerCompanyInfo'] ?? true) === true && $this->company['vat_number'] !== '' ? $this->t('col_vat').' '.$this->company['vat_number'] : '',
            ($this->layout['footerCompanyInfo'] ?? true) === true && $this->company['iban'] !== '' ? 'IBAN '.$this->company['iban'] : '',
            (string) ($this->layout['footerText'] ?? ''),
        ]));
        for ($index = 0; $index < $count; $index++) {
            $this->pdf->setPage($index);
            $this->pdf->line(self::LEFT, PdfDocument::A4_HEIGHT - 44, self::RIGHT, PdfDocument::A4_HEIGHT - 44, $this->accent, 0.8);
            $this->pdf->text($companyLine, self::LEFT, PdfDocument::A4_HEIGHT - 36, 7.5, false, self::MUTED);
            if ($count > 1 && ($this->layout['pageNumbers'] ?? true) === true) {
                $this->pdf->text($this->t('page', ['page' => (string) ($index + 1), 'count' => (string) $count]), self::RIGHT, PdfDocument::A4_HEIGHT - 36, 7.5, false, self::MUTED, 'right');
            }
        }
    }

    private function paragraph(string $text, float $size = 9.5, string $color = '#1d2733'): void
    {
        foreach ($this->pdf->wrap($text, self::RIGHT - self::LEFT, $size) as $line) {
            if ($this->top + $size * 1.4 > self::BOTTOM) {
                $this->header('', false);
            }
            $this->pdf->text($line, self::LEFT, $this->top, $size, false, $color);
            $this->top += $size * 1.4;
        }
        $this->top += 6;
    }

    /**
     * The own logo of Documentopmaak (a PNG data address), with its width/height ratio.
     *
     * @return array{png: string, ratio: float}|null
     */
    private function logo(): ?array
    {
        if (($this->layout['logoMode'] ?? '') !== 'custom') {
            return null;
        }
        $logo = (string) ($this->layout['logo'] ?? '');
        if (! str_starts_with($logo, 'data:image/png;base64,')) {
            return null;
        }
        $png = base64_decode(substr($logo, 22), true);
        if (! is_string($png) || strlen($png) < 24) {
            return null;
        }
        $size = unpack('Nwidth/Nheight', substr($png, 16, 8));
        $width = is_array($size) && is_int($size['width'] ?? null) ? $size['width'] : 0;
        $height = is_array($size) && is_int($size['height'] ?? null) ? $size['height'] : 0;

        return $width > 0 && $height > 0 ? ['png' => $png, 'ratio' => min(6, $width / $height)] : null;
    }

    public static function money(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';

        return '€ '.$sign.number_format(abs($cents) / 100, 2, ',', '.');
    }

    private function day(string $isoDate): string
    {
        [$year, $month, $day] = array_map('intval', explode('-', $isoDate));

        return $this->language === 'en' ? sprintf('%02d/%02d/%d', $day, $month, $year) : sprintf('%d-%d-%d', $day, $month, $year);
    }

    private static function color(bool|int|string $value, string $fallback): string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? $value : $fallback;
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
