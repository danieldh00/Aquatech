<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceLifecycle;
use App\Domains\Invoices\WebOrderInvoicer;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Orders\OrderConfirmationMail;
use App\Domains\Webshop\Orders\OrderPayments;
use App\Domains\Webshop\Orders\OrderRefused;
use App\Domains\Webshop\Orders\PaymentGateway;
use App\Domains\Webshop\Orders\PrepaymentInstructions;
use App\Domains\Webshop\Orders\ProviderPayment;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Domains\Webshop\Orders\WebOrderPayment;
use App\Domains\Webshop\Returns\WebReturn;
use App\Domains\Webshop\Returns\WebReturnLine;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\Support\FakesPdok;
use Tests\Support\OrderRows;
use Tests\TestCase;

/**
 * Paying a sales order from a quote up front (ADR 0173, Melding: TAK-0371): the amount is the order minus the deposit
 * that is kept for it, one deposit never pays two orders, and only the amount that is due now counts.
 */
final class QuotePrepaymentTest extends TestCase
{
    use FakesPdok;
    use OrderRows;
    use RefreshDatabase;
    use WebshopTestHelpers;

    private string $providerStatus = 'open';

    /** What happens to the order while the provider is asked. */
    private ?Closure $whileAsked = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePdok();
        Mail::fake();
        $settings = app(Settings::class);
        foreach (['shopPublicUrl' => 'https://shop.example.test', 'mailGraphTenantId' => 'tuin.example', 'mailGraphClientId' => '0193a1c2-7d4e-7f00-8a00-00000000c009', 'mailSender' => 'winkel@example.nl', 'mailGraphSecret' => 'geheim-van-graph'] as $key => $value) {
            $settings->set($key, $value);
        }
        $test = $this;
        $this->app->instance(PaymentGateway::class, new class($test) implements PaymentGateway
        {
            private int $made = 0;

            public function __construct(private readonly QuotePrepaymentTest $test) {}

            public function available(): bool
            {
                return true;
            }

            public function create(WebOrder $order, string $redirectUrl, string $webhookUrl): ProviderPayment
            {
                $this->made++;

                return new ProviderPayment('tr_'.$this->made, 'open', $order->total_incl_cents, 'https://pay.example.test/'.$this->made, $order->id);
            }

            public function fetch(string $providerId): ProviderPayment
            {
                $payment = WebOrderPayment::query()->where('provider_id', $providerId)->sole();

                return new ProviderPayment($providerId, $this->test->providerStatus(), $payment->amount_cents, null, $payment->web_order_id);
            }
        });
        $this->actingAs(User::factory()->admin()->create());
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'werkorder-automatisch' => false]);
    }

    public function providerStatus(): string
    {
        if ($this->whileAsked !== null) {
            ($this->whileAsked)();
        }

        return $this->providerStatus;
    }

    public function test_quote_order_payment_and_invoice_of_a_private_customer_are_the_same_amount(): void
    {
        // 10 x 1,03 excl. is 12,46; ten times the rounded price incl. VAT (1,25) would be 12,50.
        $quote = $this->accepted([['description' => 'Sproeier', 'quantity' => '10', 'unit' => 'st', 'unit_price_cents' => 103, 'vat_rate' => 21, 'section' => 'materiaal']], null);
        $order = $this->order($quote);
        $this->assertSame(1246, $order->total_incl_cents);

        $this->pay($order);
        $this->assertSame(1246, WebOrderPayment::query()->sole()->amount_cents);
        $this->assertSame(WebOrder::PAY_PAID, $order->refresh()->pay_status);
        $this->assertSame(0, DB::table('web_order_refunds')->count());
        $this->assertSame([$order->excl_cents, $order->vat_cents, 1246], array_values(Invoice::query()->where('web_order_id', $order->id)->sole()->only(['excl_cents', 'vat_cents', 'total_cents'])));
    }

    public function test_the_payment_instruction_names_the_account_of_the_kind_of_quote(): void
    {
        $quote = $this->accepted($this->lines(), null);
        $order = $this->order($quote);
        app(Settings::class)->set('quoteProfile', ['companyName' => 'Algemeen BV', 'iban' => 'NL91ABNA0417164300']);
        app(Settings::class)->set('documentLayoutInstallation', ['companyName' => 'Tuinaanleg Test', 'companyIban' => 'NL02RABO0123456789']);

        foreach (['installatie' => 'NL02RABO0123456789 ten name van Tuinaanleg Test', 'handel' => 'NL91ABNA0417164300 ten name van Algemeen BV'] as $kind => $account) {
            DB::table('quotes')->where('id', $quote)->update(['kind' => $kind]);
            $this->assertStringContainsString($account, app(PrepaymentInstructions::class)->of($order)['transfer']);
        }
    }

    public function test_an_unpaid_deposit_comes_first_and_then_comes_off_one_order_only(): void
    {
        $quote = $this->accepted($this->lines(), 5000);
        $ids = array_column((array) $this->getJson('/api/quotes/'.$quote.'/order')->assertOk()->json('open.lines'), 'id');
        // Two prepaid orders of 60,50 each; the deposit is 50,00.
        $first = $this->order($quote, [['line_id' => $ids[0], 'quantity_hundredths' => 500]]);
        $second = $this->order($quote, [['line_id' => $ids[0], 'quantity_hundredths' => 500]]);
        $this->getJson('/api/webshop/orders/'.$first->id)->assertOk()->assertJsonPath('prepayment.due_cents', 1050);
        $this->getJson('/api/webshop/orders/'.$second->id)->assertOk()->assertJsonPath('prepayment.due_cents', 6050);

        $this->postJson('/api/webshop/orders/'.$first->id.'/payment-received', ['due_cents' => 1050])->assertConflict()->assertJsonPath('code', 'deposit_open');
        try {
            app(OrderPayments::class)->start($first);
            $this->fail('The deposit is not paid yet.');
        } catch (OrderRefused $refused) {
            $this->assertSame('deposit_open', $refused->reason);
        }
        $this->payDeposit($quote);

        $this->postJson('/api/webshop/orders/'.$first->id.'/payment-received', ['due_cents' => 1050])->assertOk();
        $this->pay($second);
        $this->assertSame(6050, WebOrderPayment::query()->where('web_order_id', $second->id)->sole()->amount_cents);
        $this->assertSame(WebOrder::PAY_PAID, $second->refresh()->pay_status);

        // So does the mail that the payment came in.
        foreach ([[$first, '10,50'], [$second, '60,50']] as [$order, $amount]) {
            Mail::assertQueued(OrderConfirmationMail::class, static fn (OrderConfirmationMail $mail): bool => $mail->paid && $mail->number === $order->number
                && preg_match('/betaling van \D*'.$amount.' ontvangen/u', implode("\n", $mail->paragraphs)) === 1);
        }
        // The invoices ask what was paid: 10,50 and 60,50.
        $this->assertSame(1050, Invoice::query()->where('web_order_id', $first->id)->sole()->total_cents);
        $this->assertSame(6050, Invoice::query()->where('web_order_id', $second->id)->sole()->total_cents);
    }

    public function test_an_order_that_the_deposit_covers_is_paid_as_soon_as_the_deposit_is(): void
    {
        $quote = $this->accepted($this->lines(), 5000);
        $ids = array_column((array) $this->getJson('/api/quotes/'.$quote.'/order')->assertOk()->json('open.lines'), 'id');
        // 24,20 of the 50,00: nothing left to pay, but the deposit itself is not paid yet.
        $first = $this->order($quote, [['line_id' => $ids[0], 'quantity_hundredths' => 200]]);
        $this->assertSame(WebOrder::PAY_OPEN, $first->pay_status);
        $how = app(PrepaymentInstructions::class)->of($first);
        $this->assertSame([0, false], [$how['amount_cents'], $how['online']]);
        $this->assertStringContainsString('dekt deze bestelling', $how['transfer']);

        $this->payDeposit($quote);
        $this->assertSame(WebOrder::PAY_PAID, $first->refresh()->pay_status);
        $this->assertSame(0, Invoice::query()->where('web_order_id', $first->id)->sole()->total_cents);

        // The deposit is paid now: the next covered order is paid at once, one that is more than what is left is not.
        $second = $this->order($quote, [['line_id' => $ids[0], 'quantity_hundredths' => 200]]);
        $this->assertSame(WebOrder::PAY_PAID, $second->pay_status);
        $third = $this->order($quote);
        $this->assertSame(WebOrder::PAY_OPEN, $third->pay_status);
        // 72,60 minus the last 1,60 of the deposit.
        $this->getJson('/api/webshop/orders/'.$third->id)->assertOk()->assertJsonPath('prepayment.due_cents', 7100);
    }

    public function test_a_covered_order_can_be_cancelled_and_its_deposit_settles_the_next(): void
    {
        $quote = $this->accepted($this->lines(), 5000);
        $this->payDeposit($quote);
        $ids = array_column((array) $this->getJson('/api/quotes/'.$quote.'/order')->assertOk()->json('open.lines'), 'id');
        // 48,40 is covered by the 50,00, the 24,20 after it is not (1,60 left).
        $first = $this->order($quote, [['line_id' => $ids[0], 'quantity_hundredths' => 400]]);
        $second = $this->order($quote, [['line_id' => $ids[0], 'quantity_hundredths' => 200]]);
        $this->assertSame([WebOrder::PAY_PAID, WebOrder::PAY_OPEN], [$first->pay_status, $second->pay_status]);

        $this->postJson('/api/webshop/orders/'.$first->id.'/cancel')->assertOk()->assertJsonPath('order.status', WebOrder::CANCELLED);
        $this->assertNotNull(Invoice::query()->where('web_order_id', $first->id)->where('kind', Invoice::INVOICE)->sole()->credited_at);
        $this->assertSame(WebOrder::PAY_PAID, $second->refresh()->pay_status);
        $this->getJson('/api/quotes/'.$quote.'/order')->assertOk()->assertJsonPath('open.lines.0.open_hundredths', 800);

        // An order that was paid for itself still needs its money back first.
        $third = $this->order($quote);
        $this->postJson('/api/webshop/orders/'.$third->id.'/payment-received', ['due_cents' => $this->getJson('/api/webshop/orders/'.$third->id)->json('prepayment.due_cents')])->assertOk();
        $this->postJson('/api/webshop/orders/'.$third->id.'/cancel')->assertConflict()->assertJsonPath('code', 'paid_needs_refund');
    }

    public function test_a_covered_order_with_an_added_line_can_be_cancelled(): void
    {
        [$first, $second, $supplement] = $this->coveredWithAddition();
        $this->getJson('/api/webshop/orders/'.$first->id)->assertOk()->assertJsonPath('prepayment.covered', true);

        $this->postJson('/api/webshop/orders/'.$first->id.'/cancel')->assertOk()->assertJsonPath('order.status', WebOrder::CANCELLED);
        $this->assertNotNull($supplement->refresh()->credited_at);
        $this->assertSame(0, Invoice::query()->where('web_order_id', $first->id)->where('kind', Invoice::INVOICE)->whereNull('credited_at')->count());
        $this->assertSame(WebOrder::PAY_PAID, $second->refresh()->pay_status);
        // A late run of the listener makes no new invoice for the cancelled order.
        Invoice::query()->whereKey($supplement->id)->update(['web_order_id' => null, 'web_order_change_id' => null]);
        $this->assertNull(app(WebOrderInvoicer::class)->supplement($first->id, (string) $supplement->web_order_change_id));
    }

    public function test_a_covered_order_with_a_paid_addition_first_needs_that_invoice_credited(): void
    {
        [$first, $second, $supplement] = $this->coveredWithAddition();
        $this->postJson('/api/invoices/'.$supplement->id.'/paid', ['paid' => true])->assertOk();

        $refused = $this->postJson('/api/webshop/orders/'.$first->id.'/cancel')->assertConflict()->assertJsonPath('code', 'addition_paid');
        $message = $refused->json('message');
        $this->assertIsString($message);
        $this->assertStringContainsString((string) $supplement->number, $message);
        $this->assertSame([WebOrder::NEW, WebOrder::PAY_PAID], [$first->refresh()->status, $first->pay_status]);
        $this->assertSame(2, Invoice::query()->where('web_order_id', $first->id)->where('kind', Invoice::INVOICE)->whereNull('credited_at')->count());

        $credit = $this->postJson('/api/invoices/'.$supplement->id.'/credit')->assertCreated()->json('id');
        $this->assertIsString($credit);
        $this->postJson('/api/invoices/'.$credit.'/finalize')->assertOk();
        $this->postJson('/api/webshop/orders/'.$first->id.'/cancel')->assertOk();
        $this->assertSame(WebOrder::PAY_PAID, $second->refresh()->pay_status);
    }

    public function test_an_order_paid_by_the_bank_with_an_added_line_still_needs_a_refund(): void
    {
        $quote = $this->accepted($this->lines(), 5000);
        $this->payDeposit($quote);
        $order = $this->order($quote);
        $this->postJson('/api/webshop/orders/'.$order->id.'/payment-received', ['due_cents' => 7100])->assertOk();
        $this->addLine($order);

        $this->getJson('/api/webshop/orders/'.$order->id)->assertOk()->assertJsonPath('prepayment.covered', false);
        $this->postJson('/api/webshop/orders/'.$order->id.'/cancel')->assertConflict()->assertJsonPath('code', 'paid_needs_refund');
    }

    public function test_a_covered_order_that_is_partly_shipped_keeps_its_deposit(): void
    {
        $quote = $this->accepted($this->lines(), 5000);
        $this->payDeposit($quote);
        $line = $this->getJson('/api/quotes/'.$quote.'/order')->assertOk()->json('open.lines.0.id');
        $first = $this->order($quote, [['line_id' => $line, 'quantity_hundredths' => 400]]);
        $second = $this->order($quote, [['line_id' => $line, 'quantity_hundredths' => 200]]);
        $this->shipmentRow($first->id);

        $this->postJson('/api/webshop/orders/'.$first->id.'/cancel')->assertConflict()->assertJsonPath('code', 'not_cancellable');
        $this->assertSame([WebOrder::NEW, WebOrder::PAY_PAID], [$first->refresh()->status, $first->pay_status]);
        $this->assertNull(Invoice::query()->where('web_order_id', $first->id)->where('kind', Invoice::INVOICE)->sole()->credited_at);
        $this->assertSame(WebOrder::PAY_OPEN, $second->refresh()->pay_status);
    }

    public function test_cancelling_a_covered_order_with_a_running_payment_changes_nothing(): void
    {
        $quote = $this->accepted($this->lines(), 5000);
        $this->payDeposit($quote);
        $line = $this->getJson('/api/quotes/'.$quote.'/order')->assertOk()->json('open.lines.0.id');
        $first = $this->order($quote, [['line_id' => $line, 'quantity_hundredths' => 400]]);
        $second = $this->order($quote, [['line_id' => $line, 'quantity_hundredths' => 200]]);
        app(OrderPayments::class)->start($second);
        // The deposit that comes free covers the second order while its online payment is still open.
        $this->postJson('/api/webshop/orders/'.$first->id.'/cancel')->assertOk();
        $this->assertSame(WebOrder::PAY_PAID, $second->refresh()->pay_status);

        $this->postJson('/api/webshop/orders/'.$second->id.'/cancel')->assertConflict()->assertJsonPath('code', 'payment_running');
        $this->assertSame([WebOrder::NEW, WebOrder::PAY_PAID], [$second->refresh()->status, $second->pay_status]);
        $this->assertNull(Invoice::query()->where('web_order_id', $second->id)->where('kind', Invoice::INVOICE)->sole()->credited_at);
    }

    public function test_the_invoice_of_a_business_order_is_exactly_what_was_paid(): void
    {
        $quote = $this->accepted([['description' => 'Pomp', 'quantity' => '1', 'unit' => 'st', 'unit_price_cents' => 10007, 'vat_rate' => 21, 'section' => 'materiaal']], 5000);
        $this->payDeposit($quote);
        $order = $this->order($quote);
        $order->forceFill(['prices_excl' => true])->save();
        $this->postJson('/api/webshop/orders/'.$order->id.'/payment-received', ['due_cents' => 7108])->assertOk();

        $this->assertSame(7108, Invoice::query()->where('web_order_id', $order->id)->sole()->total_cents);
    }

    public function test_a_cancelled_order_gives_its_deposit_to_the_next(): void
    {
        $quote = $this->accepted($this->lines(), 5000);
        $this->payDeposit($quote);
        $ids = array_column((array) $this->getJson('/api/quotes/'.$quote.'/order')->assertOk()->json('open.lines'), 'id');
        $first = $this->order($quote, [['line_id' => $ids[0], 'quantity_hundredths' => 500]]);
        $second = $this->order($quote, [['line_id' => $ids[0], 'quantity_hundredths' => 500]]);
        $this->postJson('/api/webshop/orders/'.$first->id.'/cancel')->assertOk();

        $this->getJson('/api/webshop/orders/'.$second->id)->assertOk()->assertJsonPath('prepayment.due_cents', 1050);
    }

    public function test_a_payment_that_is_too_low_by_now_does_not_count_and_goes_back(): void
    {
        $quote = $this->accepted($this->lines(), 5000);
        $this->payDeposit($quote);
        $order = $this->order($quote);
        app(OrderPayments::class)->start($order);
        $this->assertSame(7100, WebOrderPayment::query()->sole()->amount_cents);

        // The deposit is credited while the customer is at the payment page: now the whole order is due.
        Invoice::query()->where('quote_id', $quote)->whereNotNull('deposit')->update(['credited_at' => now()]);
        $this->providerStatus = 'paid';
        app(OrderPayments::class)->sync($order);

        $this->assertNotSame(WebOrder::PAY_PAID, $order->refresh()->pay_status);
        $this->assertDatabaseHas('web_order_refunds', ['web_order_id' => $order->id, 'amount_cents' => 7100]);
        $this->assertDatabaseHas('audit_log', ['event' => 'webshop_payment_wrong_amount']);
        $this->getJson('/api/webshop/orders/'.$order->id)->assertOk()->assertJsonPath('prepayment.due_cents', 12100);
        // The employee still looks at the old amount.
        $this->postJson('/api/webshop/orders/'.$order->id.'/payment-received', ['due_cents' => 7100])->assertConflict()->assertJsonPath('code', 'amount_changed');
        $this->assertNotSame(WebOrder::PAY_PAID, $order->refresh()->pay_status);

        // A deposit is deducted again, so 71,00 is due again: the refunded payment still does not count.
        Invoice::query()->where('quote_id', $quote)->whereNotNull('deposit')->update(['credited_at' => null]);
        $this->getJson('/api/webshop/orders/'.$order->id)->assertOk()->assertJsonPath('prepayment.due_cents', 7100);
        app(OrderPayments::class)->sync($order);
        $this->assertNotSame(WebOrder::PAY_PAID, $order->refresh()->pay_status);
        $this->assertSame(1, DB::table('web_order_refunds')->count());
    }

    public function test_an_online_payment_after_a_registered_bank_payment_goes_back(): void
    {
        $order = $this->order($this->accepted($this->lines(), null));
        app(OrderPayments::class)->start($order);
        // Also while the webshop is off: orders from quotes are paid too.
        app(Settings::class)->set('modules', ['webshop' => false, 'webshop-bestellen' => false]);
        $this->postJson('/api/webshop/orders/'.$order->id.'/payment-received', ['due_cents' => 12100])->assertOk();

        $this->providerStatus = 'paid';
        app(OrderPayments::class)->sync($order);
        $this->assertDatabaseHas('web_order_refunds', ['web_order_id' => $order->id, 'amount_cents' => 12100]);
        $this->assertDatabaseHas('audit_log', ['event' => 'webshop_payment_duplicate']);
        $this->assertNotNull($order->refresh()->payment_registered_by);
    }

    public function test_a_bank_payment_is_refused_when_the_order_went_to_a_work_order_meanwhile(): void
    {
        $order = $this->order($this->accepted($this->lines(), null));
        app(OrderPayments::class)->start($order);
        $this->whileAsked = static fn () => DB::table('web_orders')->where('id', $order->id)->update(['status' => WebOrder::WORK_ORDER]);

        $this->postJson('/api/webshop/orders/'.$order->id.'/payment-received', ['due_cents' => 12100])->assertConflict()->assertJsonPath('code', 'not_registrable');
        $this->assertNotSame(WebOrder::PAY_PAID, $order->refresh()->pay_status);
    }

    public function test_the_confirmation_of_a_change_names_only_what_was_paid(): void
    {
        $order = $this->order($this->accepted($this->lines(), null));
        $this->postJson('/api/webshop/orders/'.$order->id.'/payment-received', ['due_cents' => 12100])->assertOk();
        $article = $this->shopArticle('PIJP-32', 1000);
        Mail::fake();
        $this->postJson('/api/webshop/orders/'.$order->id.'/changes', ['changes' => [['op' => 'add', 'code' => $article->code, 'qty' => 5]]])->assertOk();

        Mail::assertQueued(OrderConfirmationMail::class, static function (OrderConfirmationMail $mail): bool {
            $text = implode("\n", $mail->paragraphs);

            return preg_match('/betaling van \D*121,00 ontvangen/u', $text) === 1 && preg_match('/na je betaling is toegevoegd \(\D*60,50\).*aparte factuur/u', $text) === 1;
        });
    }

    public function test_the_confirmation_of_a_change_to_a_covered_order_names_no_payment(): void
    {
        $quote = $this->accepted($this->lines(), 12100);
        $order = $this->order($quote);
        $this->payDeposit($quote);
        $this->assertSame(WebOrder::PAY_PAID, $order->refresh()->pay_status);
        $article = $this->shopArticle('PIJP-32', 1000);
        Mail::fake();
        $this->postJson('/api/webshop/orders/'.$order->id.'/changes', ['changes' => [['op' => 'add', 'code' => $article->code, 'qty' => 5]]])->assertOk();

        Mail::assertQueued(OrderConfirmationMail::class, static function (OrderConfirmationMail $mail): bool {
            $text = implode("\n", $mail->paragraphs);

            return ! str_contains($text, 'je betaling') && str_contains($text, 'De aanbetaling op de offerte dekt deze bestelling') && preg_match('/later is toegevoegd \(\D*60,50\).*aparte factuur/u', $text) === 1;
        });
    }

    public function test_an_unpaid_deposit_is_asked_before_the_order(): void
    {
        app(Settings::class)->set('quoteProfile', ['companyName' => 'Algemeen BV', 'iban' => 'NL91ABNA0417164300']);
        $quote = $this->accepted($this->lines(), 5000);
        $order = $this->order($quote);
        $order->forceFill(['customer_id' => $this->customer()->id])->save();
        $how = app(PrepaymentInstructions::class)->of($order);
        $this->assertSame([7100, false], [$how['amount_cents'], $how['online']]);
        $this->assertStringStartsWith('Betaal eerst de factuur van de aanbetaling', $how['transfer']);
        $this->assertStringContainsString('NL91ABNA0417164300', $how['transfer']);

        app(Settings::class)->set('quoteProfile', ['companyName' => 'Algemeen BV', 'iban' => '']);
        $this->assertStringEndsWith('We sturen je daarvoor de betaalgegevens.', app(PrepaymentInstructions::class)->of($order)['transfer']);
        app(Settings::class)->set('quoteProfile', ['companyName' => 'Algemeen BV', 'iban' => 'NL91ABNA0417164300']);

        $this->payDeposit($quote);
        $how = app(PrepaymentInstructions::class)->of($order->refresh());
        $this->assertSame([7100, true], [$how['amount_cents'], $how['online']]);
        $this->assertStringStartsWith('Maak ', $how['transfer']);
    }

    public function test_what_was_credited_of_a_deposit_is_not_settled_on_an_order(): void
    {
        $quote = $this->accepted($this->lines(), 5000);
        $this->payDeposit($quote);
        $deposit = Invoice::query()->where('quote_id', $quote)->whereNotNull('deposit')->sole();
        $lifecycle = app(InvoiceLifecycle::class);
        $credit = $lifecycle->creditPart($deposit, static fn (array $open): array => array_map(static fn (array $entry): int => intdiv($entry['whole'] * 2, 5), $open), [], 'Test', null);
        $this->assertNotNull($credit);
        $this->assertSame(-2000, $lifecycle->finalize($credit, null)->total_cents);

        // 121,00 minus the 30,00 that is left of the deposit.
        $this->getJson('/api/webshop/orders/'.$this->order($quote)->id)->assertOk()->assertJsonPath('prepayment.due_cents', 9100);
    }

    public function test_a_returned_piece_that_the_deposit_paid_opens_the_deposit_again(): void
    {
        $quote = $this->accepted($this->lines(), 5000);
        $this->payDeposit($quote);
        $line = $this->getJson('/api/quotes/'.$quote.'/order')->assertOk()->json('open.lines.0.id');
        $first = $this->order($quote, [['line_id' => $line, 'quantity_hundredths' => 400]]);
        $invoice = Invoice::query()->where('web_order_id', $first->id)->sole();
        $this->assertSame(0, $invoice->total_cents);
        $lifecycle = app(InvoiceLifecycle::class);
        $credit = $lifecycle->creditPart($invoice, static fn (array $open): array => array_map(static fn (array $entry): int => $entry['line']->is_deposit ? 0 : 100, $open), [], 'Test', null);
        $this->assertNotNull($credit);
        $this->assertSame(0, $lifecycle->finalize($credit, null)->total_cents);

        // 24,20 for two more; 1,60 was left of the deposit and 12,10 came back.
        $second = $this->order($quote, [['line_id' => $line, 'quantity_hundredths' => 200]]);
        $this->getJson('/api/webshop/orders/'.$second->id)->assertOk()->assertJsonPath('prepayment.due_cents', 2420 - 160 - 1210);
    }

    public function test_a_forgotten_draft_deposit_cannot_be_asked_on_top_of_the_whole_quote(): void
    {
        // With a discount the quote becomes an order as a whole.
        $quote = $this->accepted([...$this->lines(), ['description' => 'Korting', 'quantity' => '1', 'unit_price_cents' => -1000, 'vat_rate' => 21, 'section' => 'materiaal']], 60000);
        $deposit = Invoice::query()->where('quote_id', $quote)->whereNotNull('deposit')->sole();
        $deposit->forceFill(['status' => Invoice::DRAFT, 'number' => null, 'number_prefix' => null, 'number_year' => null, 'number_sequence' => null, 'finalized_at' => null])->save();
        $this->pay($order = $this->order($quote));
        // A draft is not deducted, so the order was invoiced in full.
        $full = Invoice::query()->where('web_order_id', $order->id)->sole();
        $this->assertSame($order->total_incl_cents, $full->total_cents);

        $this->postJson('/api/invoices/'.$deposit->id.'/finalize')->assertConflict()->assertJsonPath('code', 'deposit_too_much');
    }

    public function test_the_suggested_refund_leaves_the_discount_and_a_separately_invoiced_addition_out(): void
    {
        $quote = $this->accepted([...$this->lines(), ['description' => 'Korting', 'quantity' => '1', 'unit_price_cents' => -1000, 'vat_rate' => 21, 'section' => 'materiaal']], null);
        $order = $this->order($quote);
        $this->pay($order);
        $this->addLine($order->refresh());
        $lines = WebOrderLine::query()->where('web_order_id', $order->id)->where('line_excl_cents', '>', 0)->orderBy('position')->get();

        // The added pipe (12,10) is on an invoice of its own that is not paid online.
        $this->assertSame(0, $this->suggested($order, $lines[2], 1, WebReturn::REQUESTED));
        // Three of ten pieces, 30,00 of the 980,00 excl. VAT, take 0,31 of the 10,00 along; all ten are 100,00 less 1,02.
        $this->assertSame(3592, $this->suggested($order, $lines[0], 3, WebReturn::APPROVED));
        $this->assertSame(11977 - 3592, $this->suggested($order, $lines[0], 7, WebReturn::REQUESTED));
    }

    private function suggested(WebOrder $order, WebOrderLine $line, int $qty, string $status): mixed
    {
        $return = new WebReturn;
        $return->forceFill(['web_order_id' => $order->id, 'number' => 'R2026-'.WebReturn::query()->count(), 'status' => $status, 'reason' => 'niet_nodig'])->save();
        (new WebReturnLine)->forceFill(['web_return_id' => $return->id, 'web_order_line_id' => $line->id, 'requested_qty' => $qty, 'qty' => $qty])->save();

        return $this->getJson('/api/webshop/returns/'.$return->id)->assertOk()->json('suggested_refund_cents');
    }

    private function pay(WebOrder $order): void
    {
        app(OrderPayments::class)->start($order);
        $this->providerStatus = 'paid';
        app(OrderPayments::class)->sync($order);
    }

    /**
     * An order that the deposit covers with a line added after it was paid, and a next order that waits for the deposit.
     *
     * @return array{WebOrder, WebOrder, Invoice}
     */
    private function coveredWithAddition(): array
    {
        $quote = $this->accepted($this->lines(), 5000);
        $this->payDeposit($quote);
        $line = $this->getJson('/api/quotes/'.$quote.'/order')->assertOk()->json('open.lines.0.id');
        $first = $this->order($quote, [['line_id' => $line, 'quantity_hundredths' => 400]]);
        $second = $this->order($quote, [['line_id' => $line, 'quantity_hundredths' => 200]]);
        $this->assertSame([WebOrder::PAY_PAID, WebOrder::PAY_OPEN], [$first->pay_status, $second->pay_status]);
        $this->addLine($first);
        $supplement = Invoice::query()->where('web_order_id', $first->id)->whereNotNull('web_order_change_id')->sole();
        $this->assertGreaterThan(0, $supplement->total_cents);

        return [$first, $second, $supplement];
    }

    private function addLine(WebOrder $order): void
    {
        $this->shopArticle('PIJP-32', 1000);
        $this->postJson('/api/webshop/orders/'.$order->id.'/changes', ['send_confirmation' => false, 'changes' => [['op' => 'add', 'code' => 'PIJP-32', 'qty' => 1]]])->assertOk();
    }

    private function payDeposit(string $quoteId): void
    {
        $deposit = Invoice::query()->where('quote_id', $quoteId)->whereNotNull('deposit')->sole();
        $this->postJson('/api/invoices/'.$deposit->id.'/paid', ['paid' => true])->assertOk();
    }

    /**
     * @param  list<array{line_id: mixed, quantity_hundredths: int}>|null  $lines
     */
    private function order(string $quoteId, ?array $lines = null): WebOrder
    {
        $id = $this->postJson('/api/quotes/'.$quoteId.'/order', ['mail' => false, ...($lines === null ? [] : ['lines' => $lines])])->assertCreated()->json('order.id');
        $this->assertIsString($id);
        $order = WebOrder::query()->findOrFail($id);
        $this->assertTrue($order->isPrepaidSale());

        return $order;
    }

    /**
     * Ten sprinklers of 10,00 excl.: 121,00 incl. VAT.
     *
     * @return list<array<string, mixed>>
     */
    private function lines(): array
    {
        return [['description' => 'Sproeier', 'quantity' => '10', 'unit' => 'st', 'unit_price_cents' => 1000, 'vat_rate' => 21, 'section' => 'materiaal']];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function accepted(array $lines, ?int $depositCents): string
    {
        $id = $this->postJson('/api/quotes', [
            'title' => 'Beregening voortuin',
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Hoofdstraat 1\n8071 AB Nunspeet"],
            // Labour makes it an installation quote, so accepting it does not make the order by itself.
            'lines' => [...$lines, ['description' => 'Aanleg', 'quantity' => '16', 'unit' => 'uur', 'unit_price_cents' => 5500, 'vat_rate' => 21, 'section' => 'arbeid']],
            ...($depositCents === null ? [] : ['deposit' => ['on' => true, 'type' => 'amount', 'bp' => 0, 'cents' => $depositCents]]),
        ])->assertCreated()->json('id');
        $this->assertIsString($id);
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();
        DB::table('quotes')->where('id', $id)->update(['kind' => 'handel']);

        return $id;
    }
}
