<?php

namespace Tests\Feature\Pariteit;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceSender;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * @phpstan-type MailCase array{settings: array{payment_days: int, payment_text: ?string, mail_subject: ?string, mail_text: ?string}, profile: array{company_name: string, iban: string}, invoice: array{kind: string, status: string, number: string, invoice_date: string, due_date: string, payment_days: ?int, language: string, customer: array<string, string>, total_cents: int}, expected: array{to: string, subject: string, message: string}}
 *
 * Parity of the invoice mail with the old app (hub/backend/src/verkoop/invoice-mail.js). The golden file holds
 * generated invoices with the recipient, subject and text the old send form proposed
 * (scripts/omzetting/pariteit/factuurmail.mjs); the new InvoiceSender::draft must propose the same, character for
 * character: Dutch and English documents, credit notes, paid invoices, own and default texts, dates and amounts in
 * the notation of the document language. The payment reminders use the same placeholders.
 */
final class FactuurmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_proposed_mail_matches_the_old_app(): void
    {
        $decoded = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/factuurmail.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);
        /** @var list<MailCase> $cases */
        $cases = $decoded['cases'] ?? [];
        $this->assertNotEmpty($cases);
        // The old app knew one name; since ADR 0175 Handel can have its own.
        app(Settings::class)->set('documentLayout', ['companyName' => '']);
        foreach ($cases as $index => $case) {
            // Fresh instances per case: a settings object reads the stored values once.
            $settings = app(InvoiceSettings::class);
            $settings->save(array_filter($case['settings'], static fn (mixed $value): bool => $value !== null));
            $settings->saveProfile($case['profile']);
            $old = $case['invoice'];
            $invoice = new Invoice;
            $invoice->forceFill([
                'kind' => $old['kind'],
                'status' => $old['status'],
                'number' => $old['number'],
                'invoice_date' => CarbonImmutable::parse($old['invoice_date']),
                'due_date' => CarbonImmutable::parse($old['due_date']),
                'payment_days' => $old['payment_days'],
                'language' => $old['language'],
                'customer' => $old['customer'],
                'total_cents' => $old['total_cents'],
            ]);
            $draft = app(InvoiceSender::class)->draft($invoice);
            $expected = $case['expected'];
            $this->assertSame($expected['to'], $draft['to'], "case {$index}: recipient");
            $this->assertSame($expected['subject'], $draft['subject'], "case {$index}: subject");
            $this->assertSame($expected['message'], $draft['text'], "case {$index}: text");
        }
    }
}
