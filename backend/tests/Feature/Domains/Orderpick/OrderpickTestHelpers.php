<?php

namespace Tests\Feature\Domains\Orderpick;

use App\Domains\Webshop\Orders\PaymentGateway;
use App\Domains\Webshop\Orders\ProviderPayment;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use LogicException;
use Tests\Support\ShopCustomerSession;

/**
 * Builders for the orderpick tests: an order placed through the shop API (on account, unless the fields say else).
 */
trait OrderpickTestHelpers
{
    /** Online orders can be placed; no payment is started in these tests. */
    private function withOnlinePayment(): void
    {
        $this->app->instance(PaymentGateway::class, new class implements PaymentGateway
        {
            public function available(): bool
            {
                return true;
            }

            public function create(WebOrder $order, string $redirectUrl, string $webhookUrl): ProviderPayment
            {
                throw new LogicException('No payment is started in these tests.');
            }

            public function fetch(string $providerId): ?ProviderPayment
            {
                return null;
            }
        });
    }

    /**
     * @param  list<array{code: string, qty: int}>  $lines
     * @param  array<string, mixed>  $fields
     */
    private function placeOrder(array $lines, array $fields = []): string
    {
        $body = [
            'customer_id' => $this->customer('zakelijk')->id,
            'name' => 'Jan Tuin',
            'email' => 'jan@example.nl',
            'phone' => '0612345678',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'form_ms' => 5000, 'shipping_method' => 'dpd',
            'shipping_excl_cents' => 0,
            'payment_method' => 'rekening',
            'lines' => $lines,
            ...$fields,
        ];
        $headers = ShopCustomerSession::forBody([...$this->shopHeaders(), 'X-Shop-Visitor' => bin2hex(random_bytes(8))], $body);
        $id = $this->postJson('/api/shop/orders', $body, $headers)->assertCreated()->json('order.id');
        $this->assertIsString($id);

        return $id;
    }

    private function lineId(string $orderId, string $code): string
    {
        $id = WebOrderLine::query()->where('web_order_id', $orderId)->where('code', $code)->value('id');
        $this->assertIsString($id);

        return $id;
    }
}
