<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Invoices\Payments\MollieInvoiceGateway;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Orders\MollieGateway;
use App\Domains\Webshop\Orders\SettingsPayments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Payments the old app started (metadata orderId / invoiceId) must still be matched to their order or invoice after
 * cutover; the new spelling keeps working.
 */
final class MollieLegacyMetadataTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '00000000-0000-4000-8000-000000000042';

    /**
     * @param  array<string, string>  $metadata
     */
    private function fakePayment(array $metadata): void
    {
        Http::fake(['api.mollie.com/*' => Http::response([
            'id' => 'tr_test1234', 'status' => 'paid', 'amount' => ['currency' => 'EUR', 'value' => '10.00'], 'metadata' => $metadata,
        ])]);
    }

    public function test_order_payment_is_matched_with_both_spellings(): void
    {
        $gateway = new MollieGateway('test_key');
        foreach (['orderId', 'order_id'] as $key) {
            $this->fakePayment([$key => self::ID]);
            $this->assertSame(self::ID, $gateway->fetch('tr_test1234')?->orderId, $key);
        }
    }

    public function test_invoice_payment_is_matched_with_both_spellings(): void
    {
        app(Settings::class)->set(SettingsPayments::KEY_SETTING, 'test_key');
        $gateway = app(MollieInvoiceGateway::class);
        foreach (['invoiceId', 'invoice_id'] as $key) {
            $this->fakePayment([$key => self::ID]);
            $this->assertSame(self::ID, $gateway->fetch('tr_test1234')?->invoiceId, $key);
        }
    }
}
