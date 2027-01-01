<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Klanten\AddressParser;
use App\Domains\Purchasing\Listeners\PrepareSupplierOrders;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Settings\Settings;
use App\Domains\Suppliers\Supplier;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderPlaced;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The delivery address of a purchase order for a customer order comes from that order (Melding: TAK-0661).
 */
final class CustomerOrderAddressTest extends TestCase
{
    use CustomerOrderHelpers, PurchasingTestHelpers, RefreshDatabase, WebshopOn;

    private const array HOME = ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat 1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'];

    private Supplier $supplier;

    private string $articleId;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        app(Settings::class)->set('quoteProfile', ['companyName' => 'AquaTech Service', 'address' => "Industrieweg 5\n8071 AB Nunspeet", 'email' => 'info@aquatech.test']);
        $this->stockUser();
        $this->supplier = $this->supplier('Pompe Italia');
        $this->supplier->forceFill(['order_email' => 'ordini@pompe.test'])->save();
        $this->articleId = $this->article('A-1');
        $this->link($this->articleId, [[$this->supplier, 250]]);
        $this->supplierDelivers($this->articleId);
    }

    /** @param  array<string, string>  $address what is different on the customer order */
    private function concept(array $address = []): PurchaseOrder
    {
        $webOrderId = $this->webOrder([[$this->articleId, 2]]);
        $order = WebOrder::query()->findOrFail($webOrderId);
        $order->forceFill(['address' => [...$order->address, ...$address]])->save();
        app(PrepareSupplierOrders::class)->handle(new WebOrderPlaced($webOrderId));

        return PurchaseOrder::query()->where('web_order_id', $webOrderId)->sole();
    }

    /**
     * @param  array<string, string>|null  $address
     * @return TestResponse<Response>
     */
    private function deliver(PurchaseOrder $order, string $kind, ?array $address = null): TestResponse
    {
        return $this->putJson("/api/purchasing/orders/{$order->id}/delivery", ['kind' => $kind, 'address' => $address]);
    }

    /**
     * @param  array<string, string>  $address
     * @return TestResponse<Response>
     */
    private function moveCustomer(PurchaseOrder $order, array $address): TestResponse
    {
        return $this->putJson("/api/webshop/orders/{$order->web_order_id}/details", ['address' => ['name' => 'Jan Tuin', 'company' => null, 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL', ...$address],
            'email' => 'jan@example.nl', 'phone' => null]);
    }

    public function test_the_address_of_the_customer_is_filled_in_also_after_another_choice_was_saved(): void
    {
        $order = $this->concept();
        $this->deliver($order, 'magazijn')->assertOk()->assertJsonPath('delivery.address.street', 'Industrieweg 5')
            ->assertJsonPath('customer_delivery.address', self::HOME)->assertJsonPath('customer_delivery.missing', [])->assertJsonPath('customer_delivery.number', 'WEB-2026-0001');
        $this->deliver($order, 'klant')->assertOk()->assertJsonPath('delivery.address', self::HOME);
        $this->deliver($order, 'klant', [...self::HOME, 'street' => 'Achterom 2'])->assertOk()->assertJsonPath('delivery.address.street', 'Achterom 2');
        $this->postJson("/api/purchasing/orders/{$order->id}/place")->assertOk()->assertJsonPath('customer_delivery', null);
    }

    public function test_a_concept_follows_the_customer_order_but_a_typed_address_and_a_sent_order_stay(): void
    {
        $follows = $this->concept();
        $this->moveCustomer($follows, ['street' => 'Kerkweg', 'house_number' => '9', 'postcode' => '6711 ab', 'city' => 'Ede'])->assertOk()->assertJsonPath('stale.purchase_orders', []);
        $this->assertSame(['name' => 'Jan Tuin', 'street' => 'Kerkweg 9', 'postcode' => '6711 AB', 'city' => 'Ede', 'country' => 'NL'], array_replace(self::HOME, $follows->refresh()->delivery_to ?? []));

        $typed = $this->concept();
        $this->deliver($typed, 'klant', [...self::HOME, 'street' => 'Achterom 2'])->assertOk();
        $this->moveCustomer($typed, ['house_number' => '7'])->assertOk()->assertJsonPath('stale.purchase_orders', [$typed->number]);
        $this->assertSame('Achterom 2', $typed->refresh()->delivery_to['street'] ?? '');

        $sent = $this->concept();
        $this->postJson("/api/purchasing/orders/{$sent->id}/send")->assertOk();
        $this->moveCustomer($sent, ['house_number' => '7'])->assertOk()->assertJsonPath('stale.purchase_orders', [$sent->number]);
        $this->assertSame('Dorpsstraat 1', $sent->refresh()->delivery_to['street'] ?? '');
    }

    public function test_an_incomplete_address_is_never_ordered_or_sent(): void
    {
        $order = $this->concept(['postcode' => '', 'city' => '']);
        $this->getJson("/api/purchasing/orders/{$order->id}")->assertOk()->assertJsonPath('customer_delivery.missing', ['postcode', 'city']);
        $this->postJson("/api/purchasing/orders/{$order->id}/send")->assertConflict()->assertJsonPath('code', 'address_incomplete')
            ->assertJsonPath('message', 'Het afleveradres is niet compleet. Vul eerst dit in: postcode en plaats.');
        $this->postJson("/api/purchasing/orders/{$order->id}/place")->assertConflict();
        $this->deliver($order, 'klant')->assertUnprocessable()->assertJsonValidationErrors(['delivery.postcode', 'delivery.city']);
        $this->assertSame(PurchaseOrder::CONCEPT, $order->refresh()->status);
        Mail::assertNothingQueued();
        $this->deliver($order, 'klant', self::HOME)->assertOk();
        $this->postJson("/api/purchasing/orders/{$order->id}/send")->assertOk()->assertJsonPath('status', 'besteld');
    }

    public function test_an_order_for_a_customer_keeps_its_origin_when_its_lines_are_saved(): void
    {
        $order = $this->concept();
        $line = $order->lines()->firstOrFail();
        $this->putJson("/api/purchasing/orders/{$order->id}", ['supplier_id' => $order->supplier_id, 'lines' => [['article_id' => $line->article_id, 'quantity' => '3']]])->assertOk()->assertJsonPath('origin', 'klantorder');
    }

    /** The cause of the empty postcode and city: an address on one line ended up in the street as a whole. */
    public function test_an_address_typed_on_one_line_is_split(): void
    {
        $expected = ['street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071 AA', 'city' => 'Nunspeet'];
        foreach (['Dorpsstraat 1, 8071 AA Nunspeet', "Dorpsstraat 1\n8071 aa Nunspeet", 'Dorpsstraat 1 8071 AA, Nunspeet'] as $text) {
            $this->assertSame($expected, array_intersect_key(AddressParser::parse($text, 'Jan Tuin', null), $expected), $text);
        }
        $this->assertSame('', AddressParser::parse('Laan 1940', '', null)['postcode']);
    }
}
