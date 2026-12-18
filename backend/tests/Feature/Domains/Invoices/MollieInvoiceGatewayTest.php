<?php

namespace Tests\Feature\Domains\Invoices;

use App\Domains\Invoices\Payments\MollieInvoiceGateway;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Orders\SettingsPayments;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The Mollie calls for invoice payments (TAK-0124): a Dutch payment page, and the list of recent payments that the
 * hourly reconcile reads, page by page until it passes the moment, never following a page outside Mollie.
 */
final class MollieInvoiceGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const string INVOICE = '00000000-0000-4000-8000-000000000042';

    protected function setUp(): void
    {
        parent::setUp();
        app(Settings::class)->set(SettingsPayments::KEY_SETTING, 'test_key');
    }

    public function test_a_payment_asks_for_the_dutch_payment_page(): void
    {
        Http::fake(['api.mollie.com/*' => Http::response(['id' => 'tr_nieuw1', 'status' => 'open', 'amount' => ['currency' => 'EUR', 'value' => '121.00']])]);

        app(MollieInvoiceGateway::class)->create(self::INVOICE, 'F2026-0001', 12100, 'https://aquatech.test/terug', 'https://aquatech.test/api/public/invoices/x/payments', 'sleutel');

        Http::assertSent(fn (Request $request): bool => $request['locale'] === 'nl_NL' && data_get($request->data(), 'metadata.invoice_id') === self::INVOICE);
    }

    public function test_recent_payments_are_read_page_by_page_until_the_moment(): void
    {
        Http::fake([
            'api.mollie.com/v2/payments?limit=250' => Http::response([
                '_embedded' => ['payments' => [$this->payment('tr_a', '2026-12-15T10:00:00+00:00')]],
                '_links' => ['next' => ['href' => 'https://api.mollie.com/v2/payments?from=tr_b&limit=250']],
            ]),
            'api.mollie.com/v2/payments?from=tr_b&limit=250' => Http::response([
                '_embedded' => ['payments' => [$this->payment('tr_b', '2026-12-14T12:00:00+00:00'), $this->payment('tr_c', '2026-12-13T09:00:00+00:00')]],
                '_links' => ['next' => ['href' => 'https://api.mollie.com/v2/payments?from=tr_d&limit=250']],
            ]),
        ]);

        $found = app(MollieInvoiceGateway::class)->since(CarbonImmutable::parse('2026-12-14T11:43:00+01:00'));

        $this->assertSame(['tr_a', 'tr_b'], array_map(static fn ($payment): string => $payment->id, $found));
        $this->assertSame(self::INVOICE, $found[0]->invoiceId);
        Http::assertSentCount(2);
    }

    public function test_a_next_page_outside_mollie_is_never_followed(): void
    {
        Http::fake(['api.mollie.com/*' => Http::response([
            '_embedded' => ['payments' => [$this->payment('tr_a', '2026-12-15T10:00:00+00:00')]],
            '_links' => ['next' => ['href' => 'https://elders.example/v2/payments?from=tr_b']],
        ])]);

        $this->assertCount(1, app(MollieInvoiceGateway::class)->since(CarbonImmutable::parse('2026-12-01T00:00:00Z')));
        Http::assertSentCount(1);
    }

    /**
     * @return array<string, mixed>
     */
    private function payment(string $id, string $createdAt): array
    {
        return ['id' => $id, 'status' => 'paid', 'createdAt' => $createdAt, 'amount' => ['currency' => 'EUR', 'value' => '121.00'], 'metadata' => ['invoiceId' => self::INVOICE]];
    }
}
