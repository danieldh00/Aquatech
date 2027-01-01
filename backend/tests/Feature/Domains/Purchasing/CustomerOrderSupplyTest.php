<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Purchasing\Listeners\PrepareSupplierOrders;
use App\Domains\Purchasing\Mail\PurchaseOrderMail;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderLine;
use App\Domains\Purchasing\PurchaseOrders;
use App\Domains\Settings\Settings;
use App\Domains\Suppliers\Supplier;
use App\Domains\Webshop\Orders\WebOrderPaid;
use App\Domains\Webshop\Orders\WebOrderPlaced;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A customer order with articles the supplier delivers (ADR 0128, Melding: TAK-0022): a concept per supplier, sent to
 * the supplier only after a click (with PDF and a copy to the own mailbox).
 */
final class CustomerOrderSupplyTest extends TestCase
{
    use CustomerOrderHelpers, PurchasingTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        app(Settings::class)->set('quoteProfile', ['companyName' => 'AquaTech Service', 'address' => "Industrieweg 5\n8071 AB Nunspeet", 'email' => 'info@aquatech.test']);
    }

    public function test_the_article_form_saves_the_flag_and_keeps_it_when_left_out(): void
    {
        $this->stockUser();
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput())->assertCreated());
        $this->getJson("/api/articles/{$id}")->assertOk()->assertJsonPath('supplier_delivers', false);
        $this->putJson("/api/articles/{$id}", $this->articleInput(['supplier_delivers' => true]))->assertOk()->assertJsonPath('supplier_delivers', true);
        $this->putJson("/api/articles/{$id}", $this->articleInput(['name' => 'Andere naam']))->assertOk()->assertJsonPath('supplier_delivers', true);
        $this->putJson("/api/articles/{$id}", $this->articleInput(['supplier_delivers' => false]))->assertOk()->assertJsonPath('supplier_delivers', false);

        // "Geen klantkorting" (Prijsafspraken) follows the same rule: kept when left out.
        $this->getJson("/api/articles/{$id}")->assertJsonPath('no_customer_discount', false);
        $this->putJson("/api/articles/{$id}", $this->articleInput(['no_customer_discount' => true]))->assertOk()->assertJsonPath('no_customer_discount', true);
        $this->putJson("/api/articles/{$id}", $this->articleInput(['name' => 'Netto']))->assertOk()->assertJsonPath('no_customer_discount', true);
    }

    public function test_a_phased_out_article_is_not_delivered_by_the_supplier(): void
    {
        // Melding: TAK-0589.
        $this->stockUser();
        $article = $this->article('A-1');
        $this->link($article, [[$this->supplier('Bosta'), 250]]);
        $this->supplierDelivers($article);
        DB::table('articles')->where('id', $article)->update(['phase_out' => true]);
        app(PrepareSupplierOrders::class)->handle(new WebOrderPlaced($this->webOrder([[$article, 2]])));
        $this->assertSame(0, PurchaseOrder::query()->count());
    }

    public function test_a_shop_order_by_bank_transfer_waits_for_its_payment(): void
    {
        // Melding: TAK-0660.
        $this->stockUser();
        $article = $this->article('A-1');
        $this->link($article, [[$this->supplier('Bosta'), 250]]);
        $this->supplierDelivers($article);
        $id = $this->webOrder([[$article, 2]]);
        DB::table('web_orders')->where('id', $id)->update(['payment_method' => 'online', 'pay_status' => 'open', 'bank_transfer' => true]);
        app(PrepareSupplierOrders::class)->handle(new WebOrderPlaced($id));
        $this->assertSame(0, PurchaseOrder::query()->count());
        DB::table('web_orders')->where('id', $id)->update(['pay_status' => 'betaald']);
        event(new WebOrderPaid($id));
        $this->assertSame(1, PurchaseOrder::query()->count());

        // Any other order had its concepts at placing: its payment makes none again.
        $online = $this->webOrder([[$article, 1]]);
        app(PrepareSupplierOrders::class)->handle(new WebOrderPaid($online));
        $this->assertSame(1, PurchaseOrder::query()->count());
    }

    public function test_linking_a_supplier_never_ticks_the_flag(): void
    {
        $this->stockUser();
        $article = $this->article('ATN.PF230V13A');
        $this->link($article, [[$this->supplier('Bosta'), 1500]]);
        $this->getJson("/api/articles/{$article}")->assertOk()->assertJsonPath('supplier_delivers', false);
        $this->assertFalse((bool) DB::table('articles')->where('id', $article)->value('supplier_delivers'));

        // Replacing the links with two other suppliers keeps it off as well.
        $this->link($article, [[$this->supplier('Rain'), 1400], [$this->supplier('Teruplast'), 1600]]);
        $this->getJson("/api/articles/{$article}")->assertJsonPath('supplier_delivers', false);
    }

    public function test_routes_need_login_and_the_right(): void
    {
        $id = (string) Str::uuid7();
        $routes = [
            ['GET', '/api/purchasing/customer-orders'], ['POST', '/api/purchasing/customer-orders/generate'], ['GET', "/api/purchasing/orders/{$id}/pdf"],
            ['GET', "/api/purchasing/orders/{$id}/mail"], ['POST', "/api/purchasing/orders/{$id}/send"], ['PUT', "/api/purchasing/orders/{$id}/delivery"],
            ['POST', "/api/purchasing/orders/{$id}/parcels"], ['PUT', "/api/purchasing/orders/{$id}/parcels/{$id}"], ['DELETE', "/api/purchasing/orders/{$id}/parcels/{$id}"],
            ['POST', "/api/purchasing/orders/{$id}/supplier-link"], ['DELETE', "/api/purchasing/orders/{$id}/supplier-link"], ['GET', '/api/purchasing/delivery-locations'],
            ['GET', '/api/admin/delivery-locations'], ['POST', '/api/admin/delivery-locations'], ['GET', '/api/admin/dhl-tracking'], ['PUT', '/api/admin/dhl-tracking'],
        ];
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->withRole('klant')->create());
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
    }

    public function test_a_placed_order_gets_one_concept_per_preferred_supplier_with_the_customer_address(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $rain = $this->supplier('Rain');
        $first = $this->article('A-1');
        $second = $this->article('B-2');
        $third = $this->article('C-3');
        $own = $this->article('D-4');
        $loose = $this->article('E-5');
        $this->link($first, [[$bosta, 250], [$rain, 200]]);
        $this->link($second, [[$bosta, 400]]);
        $this->link($third, [[$rain, 100]]);
        $this->link($own, [[$bosta, 100]]);
        foreach ([$first, $second, $third, $loose] as $articleId) {
            $this->supplierDelivers($articleId);
        }

        // A pallet of 10 counts as 10 pieces; an article without the flag stays out.
        $webOrderId = $this->webOrder([[$first, 2, 10], [$second, 3], [$third, 1], [$own, 5], [$loose, 1]]);
        app(PrepareSupplierOrders::class)->handle(new WebOrderPlaced($webOrderId));

        $orders = PurchaseOrder::query()->where('web_order_id', $webOrderId)->orderBy('number')->get();
        $this->assertCount(2, $orders);
        $atBosta = $orders->firstWhere('supplier_id', $bosta->id);
        $this->assertInstanceOf(PurchaseOrder::class, $atBosta);
        $this->assertSame(PurchaseOrder::CONCEPT, $atBosta->status);
        $this->assertSame(PurchaseOrder::CUSTOMER_ORDER, $atBosta->origin);
        $this->assertSame(PurchaseOrder::TO_CUSTOMER, $atBosta->delivery_kind);
        $this->assertEquals(['name' => 'Jan Tuin', 'street' => 'Dorpsstraat 1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'], $atBosta->delivery_to);
        $lines = $atBosta->lines()->get();
        $this->assertSame([$first => '20.0000', $second => '3.0000'], $lines->mapWithKeys(fn ($line) => [$line->article_id => $line->quantity])->all());
        $this->assertSame([250, 400], $lines->pluck('unit_cost_cents')->all());

        // Never twice: the event again or the button only report what exists; a line without a supplier is reported.
        app(PrepareSupplierOrders::class)->handle(new WebOrderPlaced($webOrderId));
        $this->postJson('/api/purchasing/customer-orders/generate', ['web_order_id' => $webOrderId])->assertOk()
            ->assertJsonCount(0, 'created')->assertJsonCount(2, 'existing')
            ->assertJsonPath('skipped.0.code', 'C4');
        $this->assertSame(2, PurchaseOrder::query()->count());

        // Delivered at the customer: not on its way to our stock.
        $this->assertSame([], app(PurchaseOrders::class)->incomingUnits([$first, $second, $third]));
        $this->getJson('/api/purchasing/customer-orders?web_order_id='.$webOrderId)->assertOk()
            ->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.web_order_number', 'WEB-2026-0001')
            ->assertJsonPath('items.0.delivery.kind', 'klant')
            ->assertJsonPath('items.0.delivery.lines.1', 'Dorpsstraat 1');
        Mail::assertNothingQueued();
    }

    public function test_pickup_goes_to_the_warehouse_and_the_address_can_change_on_a_concept(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1');
        $this->link($article, [[$bosta, 250]]);
        $this->supplierDelivers($article);
        $webOrderId = $this->webOrder([[$article, 4]], 'ophalen');

        $this->postJson('/api/purchasing/customer-orders/generate', ['web_order_id' => $webOrderId])->assertCreated()->assertJsonCount(1, 'created');
        $order = PurchaseOrder::query()->sole();
        $this->assertSame(PurchaseOrder::TO_WAREHOUSE, $order->delivery_kind);
        $this->assertEquals(['name' => 'AquaTech Service', 'street' => 'Industrieweg 5', 'postcode' => '8071 AB', 'city' => 'Nunspeet', 'country' => 'NL'], $order->delivery_to);
        // To our warehouse it is on its way to the stock.
        $this->assertSame([$article => 40000], app(PurchaseOrders::class)->incomingUnits([$article]));

        $url = "/api/purchasing/orders/{$order->id}/delivery";
        $this->putJson($url, ['kind' => 'ergens'])->assertUnprocessable()->assertJsonValidationErrors('delivery.kind');
        $this->putJson($url, ['kind' => 'anders', 'address' => ['name' => 'Expediteur', 'street' => '', 'city' => 'Ede']])->assertUnprocessable();
        $this->putJson($url, ['kind' => 'anders', 'address' => ['name' => 'Expediteur', 'street' => 'Haven 2', 'postcode' => '6711ab', 'city' => 'Ede', 'country' => 'de']])->assertOk()
            ->assertJsonPath('delivery.kind', 'anders')
            ->assertJsonPath('delivery.address.postcode', '6711AB')
            ->assertJsonPath('delivery.lines.3', 'DE');

        $this->postJson("/api/purchasing/orders/{$order->id}/place")->assertOk();
        $this->putJson($url, ['kind' => 'magazijn'])->assertConflict();
        $plain = $this->text($this->order($bosta, [['article_id' => $article, 'quantity' => '1']]), 'id');
        $this->putJson("/api/purchasing/orders/{$plain}/delivery", ['kind' => 'klant'])->assertConflict()->assertJsonPath('code', 'not_customer_order');
    }

    public function test_approve_and_send_orders_mails_the_pdf_with_a_copy_and_never_twice_by_accident(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $bosta->forceFill(['contact_name' => 'Piet', 'order_email' => 'orders@bosta.test', 'email' => 'info@bosta.test'])->save();
        $article = $this->article('A-1');
        $this->link($article, [[$bosta, 250]]);
        $this->supplierDelivers($article);
        $webOrderId = $this->webOrder([[$article, 2]]);
        app(PrepareSupplierOrders::class)->handle(new WebOrderPlaced($webOrderId));
        $order = PurchaseOrder::query()->sole();

        $this->getJson("/api/purchasing/orders/{$order->id}/mail")->assertOk()
            ->assertJsonPath('to', 'orders@bosta.test')
            ->assertJsonPath('subject', "Inkooporder {$order->number} van AquaTech Service")
            ->assertJsonPath('sent_at', null);
        $this->assertStringContainsString('Dorpsstraat 1', $this->text($this->getJson("/api/purchasing/orders/{$order->id}/mail"), 'text'));
        $pdf = $this->get("/api/purchasing/orders/{$order->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());

        $send = "/api/purchasing/orders/{$order->id}/send";
        $this->postJson($send, ['to' => 'geen-adres'])->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->postJson($send, ['to' => 'a@x.nl, b@x.nl, c@x.nl, d@x.nl'])->assertUnprocessable();
        $this->assertSame(PurchaseOrder::CONCEPT, $order->fresh()?->status);

        $this->postJson($send)->assertOk()->assertJsonPath('status', 'besteld')->assertJsonPath('mail_sent_to', 'orders@bosta.test');
        Mail::assertQueued(PurchaseOrderMail::class, fn (PurchaseOrderMail $mail): bool => $mail->hasTo('orders@bosta.test') && $mail->hasBcc('info@aquatech.test') && $mail->orderId === $order->id);
        $this->postJson($send)->assertConflict()->assertJsonPath('code', 'already_sent');
        $this->postJson($send, ['resend' => true, 'to' => 'piet@bosta.test', 'subject' => 'Herhaling', 'text' => 'Zie bijlage.'])->assertOk();
        Mail::assertQueued(PurchaseOrderMail::class, fn (PurchaseOrderMail $mail): bool => $mail->hasTo('piet@bosta.test') && $mail->mailSubject === 'Herhaling');
        Mail::assertQueuedCount(2);

        // An ordinary concept is not mailed (place it first); an ordered order is, without the copy.
        $plain = $this->text($this->order($bosta, [['article_id' => $article, 'quantity' => '1']]), 'id');
        $this->postJson("/api/purchasing/orders/{$plain}/send")->assertConflict()->assertJsonPath('code', 'not_sendable');
        $this->postJson("/api/purchasing/orders/{$plain}/place")->assertOk();
        $this->postJson("/api/purchasing/orders/{$plain}/send")->assertOk();
        Mail::assertQueued(PurchaseOrderMail::class, fn (PurchaseOrderMail $mail): bool => $mail->orderId === $plain && ! $mail->hasBcc('info@aquatech.test'));

        // A supplier without an address cannot be mailed.
        $rain = $this->supplier('Rain');
        $other = $this->text($this->order($rain, [['article_id' => $article, 'quantity' => '1']]), 'id');
        $this->postJson("/api/purchasing/orders/{$other}/place")->assertOk();
        $this->postJson("/api/purchasing/orders/{$other}/send")->assertConflict()->assertJsonPath('code', 'no_address');
    }

    public function test_mail_and_pdf_follow_the_language_of_the_supplier(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $bosta->forceFill(['contact_name' => 'Hans', 'email' => 'info@bosta.test', 'language' => 'de'])->save();
        $article = $this->article('A-1');
        $this->link($article, [[$bosta, 250]]);
        $order = $this->text($this->order($bosta, [['article_id' => $article, 'quantity' => '2']]), 'id');

        $mail = $this->getJson("/api/purchasing/orders/{$order}/mail")->assertOk();
        $this->assertStringStartsWith('Bestellung ', $this->text($mail, 'subject'));
        $this->assertStringStartsWith('Guten Tag Hans,', $this->text($mail, 'text'));

        // The own German text of Beheer > Mail-opmaak is the draft, Dutch keeps its own (Melding: TAK-0408).
        $this->putJson('/api/admin/mail-templates/purchase_order_de', ['subject' => 'Neue Bestellung {nummer}', 'body' => "{aanhef}\n\nBitte liefern.\n\n{afleveradres}\n\n{bedrijf}"])->assertOk();
        $own = $this->getJson("/api/purchasing/orders/{$order}/mail")->assertOk();
        $this->assertStringStartsWith('Neue Bestellung ', $this->text($own, 'subject'));
        $this->assertSame("Guten Tag Hans,\n\nBitte liefern.\n\nSobald die Ware unterwegs ist, tragen Sie bitte hier den Tracking-Link jedes Pakets ein:\n{invullink}\n\nAquaTech Service", $this->text($own, 'text'));
        $this->get("/api/purchasing/orders/{$order}/pdf")->assertOk()->assertHeader('Content-Disposition', 'inline; filename="Bestellung-'.PurchaseOrder::query()->findOrFail($order)->number.'.pdf"');

        // Automatic (empty) outside the Netherlands becomes English; Dutch chosen on purpose stays Dutch.
        $bosta->forceFill(['language' => null, 'country' => 'Belgium'])->save();
        $this->assertStringStartsWith('Purchase order ', $this->text($this->getJson("/api/purchasing/orders/{$order}/mail"), 'subject'));
        $bosta->forceFill(['language' => 'nl'])->save();
        $this->assertStringStartsWith('Inkooporder ', $this->text($this->getJson("/api/purchasing/orders/{$order}/mail"), 'subject'));
        $this->putJson("/api/suppliers/{$bosta->id}", ['name' => 'Bosta', 'language' => ''])->assertOk()->assertJsonPath('language', null);

        // The supplier form keeps the language; another value is refused.
        $this->putJson("/api/suppliers/{$bosta->id}", ['name' => 'Bosta', 'language' => 'fr'])->assertUnprocessable()->assertJsonValidationErrors('language');
        $this->putJson("/api/suppliers/{$bosta->id}", ['name' => 'Bosta', 'language' => 'en'])->assertOk()->assertJsonPath('language', 'en');
    }

    public function test_orders_and_customer_orders_of_another_organisation_are_not_found(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1');
        $this->link($article, [[$bosta, 250]]);
        $this->supplierDelivers($article);
        $webOrderId = $this->webOrder([[$article, 2]]);
        app(PrepareSupplierOrders::class)->handle(new WebOrderPlaced($webOrderId));
        $order = PurchaseOrder::query()->sole();
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('purchase_order_lines')->where('order_id', $order->id)->update(['tenant_id' => $other->id]);
        DB::table('purchase_orders')->where('id', $order->id)->update(['tenant_id' => $other->id]);
        DB::table('web_order_lines')->where('web_order_id', $webOrderId)->update(['tenant_id' => $other->id]);
        DB::table('web_orders')->where('id', $webOrderId)->update(['tenant_id' => $other->id]);

        $this->get("/api/purchasing/orders/{$order->id}/pdf")->assertNotFound();
        $this->getJson("/api/purchasing/orders/{$order->id}/mail")->assertNotFound();
        $this->postJson("/api/purchasing/orders/{$order->id}/send")->assertNotFound();
        $this->putJson("/api/purchasing/orders/{$order->id}/delivery", ['kind' => 'magazijn'])->assertNotFound();
        $this->postJson("/api/purchasing/orders/{$order->id}/parcels", ['link' => '', 'number' => 'X12345', 'carrier' => '', 'status' => null, 'expected_on' => null])->assertNotFound();
        $this->postJson("/api/purchasing/orders/{$order->id}/supplier-link")->assertNotFound();
        $this->postJson('/api/purchasing/customer-orders/generate', ['web_order_id' => $webOrderId])->assertConflict()->assertJsonPath('code', 'not_found');
        $this->getJson('/api/purchasing/customer-orders')->assertOk()->assertJsonCount(0, 'items');
        Mail::assertNothingQueued();
    }

    public function test_an_order_delivered_to_the_customer_is_finished_without_stock_or_price(): void
    {
        $id = (string) Str::uuid7();
        $this->postJson("/api/purchasing/orders/{$id}/delivered")->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->postJson("/api/purchasing/orders/{$id}/delivered")->assertForbidden();
        $this->stockUser();
        $this->postJson("/api/purchasing/orders/{$id}/delivered")->assertNotFound();
        $stock = $this->fakeStock();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('ATN.1', ['cost_price_cents' => 1500]);
        $this->link($article, [[$bosta, 1500]]);
        $this->supplierDelivers($article);
        $webOrderId = $this->webOrder([[$article, 2]]);
        $this->postJson('/api/purchasing/customer-orders/generate', ['web_order_id' => $webOrderId])->assertCreated();
        $order = PurchaseOrder::query()->sole();
        $line = PurchaseOrderLine::query()->sole();
        $line->forceFill(['unit_cost_cents' => 1800])->save();

        $this->postJson("/api/purchasing/orders/{$order->id}/delivered")->assertConflict()->assertJsonPath('code', 'status');
        $this->postJson("/api/purchasing/orders/{$order->id}/place")->assertOk();
        $refused = $this->postJson("/api/purchasing/orders/{$order->id}/receive", ['lines' => [['line_id' => $line->id, 'quantity' => '2', 'seen' => '0']]])->assertConflict();
        $this->assertStringContainsString('rechtstreeks', $this->text($refused, 'message'));

        $this->postJson("/api/purchasing/orders/{$order->id}/delivered")->assertOk()->assertJsonPath('status', 'ontvangen')->assertJsonPath('lines.0.open_quantity', '0');

        $this->assertNotNull($order->refresh()->closed_at);
        $this->assertSame([], $stock->receipts);
        $this->assertSame(1500, DB::table('articles')->where('id', $article)->value('cost_price_cents'));
        // The customer order never gets a second purchase order.
        $this->postJson('/api/purchasing/customer-orders/generate', ['web_order_id' => $webOrderId])->assertJsonPath('created', []);
        $this->assertSame(1, PurchaseOrder::query()->count());
    }

    public function test_an_order_for_the_warehouse_cannot_be_finished_as_delivered_to_the_customer(): void
    {
        $this->stockUser();
        $this->fakeStock();
        $order = $this->text($this->order($this->supplier(), [['article_id' => $this->article('A-1'), 'quantity' => '1']]), 'id');
        $this->postJson("/api/purchasing/orders/{$order}/place")->assertOk();
        $this->postJson("/api/purchasing/orders/{$order}/delivered")->assertConflict()->assertJsonPath('code', 'status');
    }
}
