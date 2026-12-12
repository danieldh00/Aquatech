<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use App\Domains\Webshop\Orders\SettingsPayments;
use App\Domains\Webshop\Refunds\MollieRefunds;
use App\Domains\Webshop\Refunds\RefundError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Refunds at Mollie (ADR 0058): the reference goes as metadata and Idempotency-Key, an earlier refund is found by it,
 * and a refusal of Mollie is final while an unreachable Mollie is tried again.
 */
final class MollieRefundsTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = 'https://api.mollie.com/v2/payments/tr_abc12345/refunds';

    public function test_without_a_key_nothing_goes_to_mollie(): void
    {
        Http::fake();
        $refunds = app(MollieRefunds::class);
        $this->assertFalse($refunds->available());
        $this->expectException(RefundError::class);
        $refunds->create('tr_abc12345', 100, 'Terugbetaling', 'ref-1');
    }

    public function test_creates_and_finds_a_refund_by_its_reference(): void
    {
        app(Settings::class)->set(SettingsPayments::KEY_SETTING, 'test_abcdefghijklmnopqrstuvwxyz1234');
        Http::fake([
            self::URL.'?limit=250' => Http::response(['_embedded' => ['refunds' => [
                ['id' => 're_other', 'status' => 'refunded', 'amount' => ['currency' => 'EUR', 'value' => '1.00'], 'metadata' => ['refund_id' => 'ref-0']],
                ['id' => 're_mine', 'status' => 'pending', 'amount' => ['currency' => 'EUR', 'value' => '12.34'], 'metadata' => ['refund_id' => 'ref-1']],
            ]]]),
            self::URL => Http::response(['id' => 're_new', 'status' => 'queued', 'amount' => ['currency' => 'EUR', 'value' => '12.34']], 201),
        ]);
        $refunds = app(MollieRefunds::class);
        $this->assertTrue($refunds->available());

        $made = $refunds->create('tr_abc12345', 1234, 'Terugbetaling bestelling WEB-2026-0001', 'ref-1');
        $this->assertSame(['re_new', 'queued', 1234], [$made->id, $made->status, $made->amountCents]);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request->hasHeader('Idempotency-Key', 'ref-1')
            && $request['amount'] === ['currency' => 'EUR', 'value' => '12.34'] && $request['metadata'] === ['refund_id' => 'ref-1']);

        $found = $refunds->find('tr_abc12345', 'ref-1');
        $this->assertSame('re_mine', $found?->id);
        $this->assertNull($refunds->find('tr_abc12345', 'ref-9'));
    }

    public function test_a_refusal_is_final_and_an_outage_is_not(): void
    {
        app(Settings::class)->set(SettingsPayments::KEY_SETTING, 'test_abcdefghijklmnopqrstuvwxyz1234');
        Http::fakeSequence(self::URL)
            ->push(['detail' => 'The amount is higher than the refundable amount'], 422)
            ->push([], 503);
        $refunds = app(MollieRefunds::class);
        try {
            $refunds->create('tr_abc12345', 100, 'x', 'ref-1');
            $this->fail('No refusal');
        } catch (RefundError $error) {
            $this->assertTrue($error->permanent);
            $this->assertSame('The amount is higher than the refundable amount', $error->getMessage());
        }
        try {
            $refunds->create('tr_abc12345', 100, 'x', 'ref-1');
            $this->fail('No refusal');
        } catch (RefundError $error) {
            $this->assertFalse($error->permanent);
        }
        $this->expectException(RefundError::class);
        $refunds->create('not-a-payment', 100, 'x', 'ref-1');
    }
}
