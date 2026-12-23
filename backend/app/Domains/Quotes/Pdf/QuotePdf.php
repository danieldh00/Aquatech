<?php

namespace App\Domains\Quotes\Pdf;

use App\Domains\Invoices\Http\InvoiceData;
use App\Domains\Quotes\Installation\PostContents;
use App\Domains\Quotes\LineDiscount;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteLine;
use App\Domains\Quotes\QuoteSettings;
use App\Domains\Quotes\Terms\QuoteTermsFiles;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Settings\DocumentFrames;
use App\Domains\Settings\FramedDocument;
use App\Support\Pdf\PdfDocument;
use Carbon\CarbonImmutable;

/**
 * The PDF of a quote in the house style (ADR 0070): address block and quote details, the lines per section, the totals
 * per VAT rate, the deposit, the terms and (after an answer) the evidence with the drawn signature. With the layout
 * "totaal" the fixed lines show no price; only the section totals and the options do. Header and footer come from the
 * shared frame of Beheer > Documentopmaak (`DocumentFrames`).
 *
 * @phpstan-import-type Content from PostContents
 */
final class QuotePdf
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

    private string $green = '';

    private string $language = 'nl';

    public function __construct(private readonly DocumentFrames $frames, private readonly QuoteSettings $settings, private readonly CompanyProfile $company) {}

    public static function fileName(Quote $quote): string
    {
        return 'offerte-'.preg_replace('/[^0-9A-Za-z._-]/', '-', $quote->number).'.pdf';
    }

    public function render(Quote $quote): string
    {
        $this->language = $quote->language === 'en' ? 'en' : 'nl';
        // The title per kind (Beheer > Offerteteksten) is Dutch; an English document keeps the plain title.
        $title = ($this->language === 'en' ? $this->t('quote') : QuoteSettings::texts($this->settings->get(), $quote->kind)['title']).' '.$quote->number;
        $this->frame = $this->frames->make($title, $quote->kind);
        $this->pdf = $this->frame->pdf;
        $this->primary = $this->frame->palette['navy'];
        $this->green = $this->frame->palette['green'];
        $this->bottom = $this->frame->bottom();
        $this->newPage();

        $this->heading($quote, $title);
        if ($quote->intro !== null && trim($quote->intro) !== '') {
            $this->paragraph($quote->intro);
        }
        $this->lines($quote);
        $this->totals($quote);

        if ($quote->vat_reverse_charge) {
            $this->paragraph($this->t('reverse', ['vat' => (string) ($quote->customer['vat_number'] ?? '')]));
        }
        $deposit = QuoteBook::depositAmount($quote);
        if ($deposit > 0) {
            $this->box($this->t('deposit').': '.self::money($deposit));
        }
        if ($quote->payment_days !== null) {
            $this->paragraph($this->t('payment', ['days' => (string) $quote->payment_days]));
        }
        if ($quote->terms !== null && trim($quote->terms) !== '') {
            $this->ensure(30);
            $this->pdf->text($this->t('terms'), self::LEFT, $this->top, 10, true, $this->primary);
            $this->top += 15;
            $this->paragraph($quote->terms, 8.5, self::MUTED);
        }
        $line = $this->language === 'en' ? QuoteSettings::ENGLISH_TERMS_LINE : QuoteSettings::texts($this->settings->get(), $quote->kind)['terms_line'];
        // Only with a file: the line says the terms are attached.
        if (trim($line) !== '' && QuoteTermsFiles::of($quote) !== null) {
            $this->paragraph(QuoteSettings::fill($line, ['bedrijf' => $this->company->get($quote->kind)['name']]), 8.5, self::MUTED);
        }
        $this->evidence($quote);

        return $this->frame->output();
    }

    private function heading(Quote $quote, string $title): void
    {
        $customer = $quote->customer;
        $this->pdf->text($this->t('to'), self::LEFT, $this->top, 8, false, self::MUTED);
        $this->pdf->text((string) ($customer['name'] ?? $quote->customer_name), self::LEFT, $this->top + 12, 10.5, true);
        $recipient = [];
        if (($customer['contact'] ?? null) !== null && $customer['contact'] !== '') {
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
        $info = [
            [$this->t('number'), $quote->number],
            [$this->t('date'), $this->day($quote->quote_date->toDateString())],
            [$this->t('valid'), $this->day($quote->valid_until->toDateString())],
        ];
        if ($quote->title !== '') {
            $info[] = [$this->t('about'), $quote->title];
        }
        if ($quote->reference !== null && $quote->reference !== '') {
            $info[] = [$this->t('reference'), $quote->reference];
        }
        if (($customer['vat_number'] ?? null) !== null && $customer['vat_number'] !== '') {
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
        $this->top = max($recipientTop, $infoTop) + 14;
        if (! $quote->delivery_same && $quote->delivery_address !== null && trim($quote->delivery_address) !== '') {
            $this->pdf->text($this->t($quote->kind === Quote::INSTALLATION ? 'work_address' : 'delivery'), self::LEFT, $this->top, 8, false, self::MUTED);
            $this->top += 12;
            $this->paragraph($quote->delivery_address, 9.5);
        }
        $this->top += 4;
        $this->pdf->text($title, self::LEFT, $this->top, 18, true, $this->primary);
        $this->top += 30;
    }

    /** True while the lines show the columns Korting and Netto: some line has a discount and prices are shown (TAK-0079). */
    private bool $discountColumns = false;

    private function lines(Quote $quote): void
    {
        $totalOnly = $quote->layout === 'totaal';
        $this->discountColumns = ! $totalOnly && $quote->lines->contains(static fn (QuoteLine $line): bool => LineDiscount::has($line->discount_type, $line->discount_bp, $line->discount_cents));
        $sectionTotals = [];
        foreach ($quote->vat_breakdown['sections'] ?? [] as $row) {
            $sectionTotals[$row['section']] = $row['amount_cents'];
        }
        $bySection = [];
        foreach ($quote->lines as $line) {
            $bySection[$line->section][] = $line;
        }
        $this->tableHead();
        foreach (array_keys(Quote::SECTIONS) as $section) {
            if (! isset($bySection[$section])) {
                continue;
            }
            $this->ensure(36, true);
            $this->pdf->text(Quote::SECTIONS[$section], self::LEFT + 4, $this->top, 9.5, true, $this->primary);
            $this->top += 15;
            foreach ($bySection[$section] as $line) {
                $this->line($quote, $line);
            }
            if ($totalOnly && isset($sectionTotals[$section])) {
                $this->ensure(16, true);
                $this->pdf->text($this->t('section_total', ['section' => mb_strtolower(Quote::SECTIONS[$section])]), self::LEFT + 4, $this->top, 9, true);
                $this->pdf->text(self::money($sectionTotals[$section]), self::RIGHT - 4, $this->top, 9, true, align: 'right');
                $this->top += 16;
            }
            $this->top += 4;
        }
        $this->top += 6;
    }

    private function line(Quote $quote, QuoteLine $line): void
    {
        $label = $line->description.($line->code !== null && $line->code !== '' ? ' ('.$line->code.')' : '');
        if ($line->optional) {
            $label = $this->t('optional').': '.$label.' – '.$this->t($line->selected ? 'chosen' : 'not_chosen');
        }
        $description = $this->pdf->wrap($label, $this->discountColumns ? 175 : 290, 9);
        $height = count($description) * 11.5 + 5;
        // The name keeps the first row of its contents on the same page.
        $contents = PostContents::of($line->installation, $line->description);
        $this->ensure($height + ($contents === [] ? 0 : 11), true);
        $color = $line->counts() ? '#1d2733' : self::MUTED;
        foreach ($description as $index => $descriptionLine) {
            $this->pdf->text($descriptionLine, self::LEFT + 4, $this->top + $index * 11.5, 9, false, $color);
        }
        $at = $this->columns();
        $this->pdf->text(str_replace('.', ',', InvoiceData::quantity($line->quantity_hundredths)), $at['qty'], $this->top, 9, false, $color, 'right');
        $this->pdf->text((string) $line->unit, $at['unit'], $this->top, 9, false, $color);
        if ($quote->showsPriceOf($line)) {
            $this->pdf->text(self::money($line->unit_price_cents), $at['price'], $this->top, 9, false, $color, 'right');
            if ($this->discountColumns) {
                $has = LineDiscount::has($line->discount_type, $line->discount_bp, $line->discount_cents);
                $discount = $line->discount_type === 'amount' ? self::money($line->discount_cents) : rtrim(rtrim(number_format($line->discount_bp / 100, 2, ',', ''), '0'), ',').'%';
                $this->pdf->text($has ? $discount : '', $at['discount'], $this->top, 9, false, $color, 'right');
                $this->pdf->text(self::money($line->netUnitPriceCents()), $at['net'], $this->top, 9, false, $color, 'right');
            }
            $this->pdf->text(self::money($line->amount_cents), self::RIGHT - 4, $this->top, 9, false, $color, 'right');
        }
        $this->pdf->text($quote->vatRateOf($line).'%', $at['vat'], $this->top, 9, false, $color, 'right');
        $this->top += $height;
        $this->contents($contents);
        $this->pdf->line(self::LEFT, $this->top - 3, self::RIGHT, $this->top - 3, self::LINE, 0.4);
    }

    /**
     * What is in a post, under its name, when the customer may see it (Melding: TAK-0410).
     *
     * @param  list<Content>  $contents
     */
    private function contents(array $contents): void
    {
        foreach ($contents as $content) {
            foreach ($this->pdf->wrap(PostContents::text($content), $this->discountColumns ? 165 : 280, 8.5) as $row) {
                $this->ensure(11, true);
                $this->pdf->text($row, self::LEFT + 14, $this->top - 2, 8.5, false, self::MUTED);
                $this->top += 11;
            }
        }
        $this->top += $contents === [] ? 0 : 2;
    }

    /**
     * The x positions of the columns; the table gets two extra columns, Korting and Netto, when a line has a discount.
     *
     * @return array{qty: float, unit: float, price: float, discount: float, net: float, vat: float}
     */
    private function columns(): array
    {
        return $this->discountColumns
            ? ['qty' => 250.0, 'unit' => 256.0, 'price' => 330.0, 'discount' => 378.0, 'net' => 430.0, 'vat' => 478.0]
            : ['qty' => 352.0, 'unit' => 358.0, 'price' => 448.0, 'discount' => 0.0, 'net' => 0.0, 'vat' => 488.0];
    }

    private function tableHead(): void
    {
        $at = $this->columns();
        $this->pdf->rect(self::LEFT, $this->top, self::RIGHT - self::LEFT, 18, self::SOFT);
        $this->pdf->text($this->t('col_description'), self::LEFT + 4, $this->top + 5, 8.5, true, $this->primary);
        $this->pdf->text($this->t('col_qty'), $at['qty'], $this->top + 5, 8.5, true, $this->primary, 'right');
        $this->pdf->text($this->t('col_unit'), $at['unit'], $this->top + 5, 8.5, true, $this->primary);
        $this->pdf->text($this->t('col_price'), $at['price'], $this->top + 5, 8.5, true, $this->primary, 'right');
        if ($this->discountColumns) {
            $this->pdf->text($this->t('col_discount'), $at['discount'], $this->top + 5, 8.5, true, $this->primary, 'right');
            $this->pdf->text($this->t('col_net'), $at['net'], $this->top + 5, 8.5, true, $this->primary, 'right');
        }
        $this->pdf->text($this->t('col_vat'), $at['vat'], $this->top + 5, 8.5, true, $this->primary, 'right');
        $this->pdf->text($this->t('col_amount'), self::RIGHT - 4, $this->top + 5, 8.5, true, $this->primary, 'right');
        $this->top += 22;
    }

    private function totals(Quote $quote): void
    {
        $rows = [[$this->t('subtotal'), self::money($quote->subtotal_cents)]];
        if ($quote->discount_total_cents !== 0) {
            $label = $this->t('discount').($quote->discount_type === 'pct' ? ' '.str_replace('.', ',', rtrim(rtrim(number_format($quote->discount_bp / 100, 2, '.', ''), '0'), '.')).'%' : '');
            $rows[] = [$label.($quote->discount_note !== null && $quote->discount_note !== '' ? ' – '.$quote->discount_note : ''), '- '.self::money($quote->discount_total_cents)];
            $rows[] = [$this->t('total_excl'), self::money($quote->excl_cents)];
        }
        foreach ($quote->vat_breakdown['vat'] ?? [] as $row) {
            $rows[] = [$this->t('vat_over', ['rate' => (string) $row['rate'], 'base' => self::money($row['excl_cents'])]), self::money($row['vat_cents'])];
        }
        $this->ensure(count($rows) * 14 + 30);
        foreach ($rows as [$label, $amount]) {
            $this->pdf->text($label, 330, $this->top, 9.5);
            $this->pdf->text($amount, self::RIGHT - 4, $this->top, 9.5, align: 'right');
            $this->top += 14;
        }
        $this->pdf->line(330, $this->top, self::RIGHT, $this->top, $this->primary, 1.4);
        $this->top += 6;
        $this->pdf->text($this->t('total'), 330, $this->top, 11, true);
        $this->pdf->text(self::money($quote->total_cents), self::RIGHT - 4, $this->top, 11, true, align: 'right');
        $this->top += 28;
    }

    /** The answer of the customer (or the staff member) with the drawn signature, when there is one. */
    private function evidence(Quote $quote): void
    {
        $acceptance = $quote->acceptance;
        if ($acceptance === null) {
            return;
        }
        $name = is_string($acceptance['name'] ?? null) ? $acceptance['name'] : '';
        $at = is_string($acceptance['at'] ?? null) ? $acceptance['at'] : '';
        $date = $at !== '' ? $this->day(CarbonImmutable::parse($at)->setTimezone('Europe/Amsterdam')->toDateString()) : '';
        $accepted = ($acceptance['answer'] ?? null) === Quote::ACCEPTED;
        $this->ensure(90);
        $this->box($this->t($accepted ? 'accepted' : 'rejected', ['name' => $name, 'date' => $date]));
        $signature = is_string($acceptance['signature'] ?? null) ? $acceptance['signature'] : null;
        if ($accepted && $signature !== null && preg_match('#^data:image/png;base64,(.+)$#', $signature, $match) === 1) {
            $png = base64_decode($match[1], true);
            if (is_string($png)) {
                $this->pdf->text($this->t('signature'), self::LEFT, $this->top, 8, false, self::MUTED);
                if ($this->pdf->image($png, self::LEFT, $this->top + 10, 160, 60)) {
                    $this->top += 76;
                }
            }
        }
    }

    private function box(string $text): void
    {
        $lines = $this->pdf->wrap($text, self::RIGHT - self::LEFT - 24, 9.5);
        $height = count($lines) * 13 + 14;
        $this->ensure($height);
        $this->pdf->rect(self::LEFT, $this->top, self::RIGHT - self::LEFT, $height, self::SOFT);
        $this->pdf->rect(self::LEFT, $this->top, 3, $height, $this->green);
        foreach ($lines as $index => $boxLine) {
            $this->pdf->text($boxLine, self::LEFT + 14, $this->top + 8 + $index * 13, 9.5);
        }
        $this->top += $height + 14;
    }

    /** Starts a new page when the next block does not fit; in the lines table the head comes back. */
    private function ensure(float $height, bool $table = false): void
    {
        if ($this->top + $height > $this->bottom) {
            $this->newPage();
            if ($table) {
                $this->tableHead();
            }
        }
    }

    private function newPage(): void
    {
        $this->top = $this->frame->newPage();
    }

    private function paragraph(string $text, float $size = 9.5, string $color = '#1d2733'): void
    {
        foreach (preg_split('/\r?\n/', $text) ?: [] as $block) {
            foreach ($this->pdf->wrap($block, self::RIGHT - self::LEFT, $size) as $line) {
                $this->ensure($size * 1.4);
                $this->pdf->text($line, self::LEFT, $this->top, $size, false, $color);
                $this->top += $size * 1.4;
            }
        }
        $this->top += 6;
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

    /**
     * @param  array<string, string>  $values
     */
    private function t(string $key, array $values = []): string
    {
        $text = QuotePdfText::get($this->language, $key);
        foreach ($values as $name => $value) {
            $text = str_replace(':'.$name, $value, $text);
        }

        return $text;
    }
}
