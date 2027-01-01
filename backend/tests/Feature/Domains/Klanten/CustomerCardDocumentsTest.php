<?php

namespace Tests\Feature\Domains\Klanten;

use App\Domains\Invoices\Invoice;
use App\Domains\Klanten\Customer;
use App\Domains\Quotes\Quote;
use App\Domains\Team\Role;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\RecordsApiContract;
use Tests\TestCase;

/**
 * The customer card lists the quotes, work orders and invoices of the customer, each part only with its own right
 * (Melding: TAK-0104).
 */
final class CustomerCardDocumentsTest extends TestCase
{
    use RecordsApiContract, RefreshDatabase;

    public function test_the_card_lists_the_documents_of_this_customer_only(): void
    {
        $customer = $this->customerWithDocuments('Jansen');
        $this->customerWithDocuments('Pietersen');

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/customers/'.$customer->id)->assertOk()
            ->assertJsonCount(1, 'quotes')->assertJsonPath('quotes.0.number', 'OF-Jansen')
            ->assertJsonCount(1, 'orders')->assertJsonPath('orders.0.number', 'WEB-Jansen')->assertJsonPath('orders.0.status_label', 'Nieuw')->assertJsonPath('orders.0.total_incl_cents', 1210)
            ->assertJsonCount(1, 'work_orders')->assertJsonPath('work_orders.0.number', 'WO-Jansen')->assertJsonPath('work_orders.0.planned_date', '2026-12-20')
            ->assertJsonCount(1, 'invoices')->assertJsonPath('invoices.0.number', 'F-Jansen')->assertJsonPath('invoices.0.due_date', '2026-12-15');
    }

    public function test_a_part_without_its_right_is_not_in_the_answer(): void
    {
        $customer = $this->customerWithDocuments('Jansen');

        // The installer has klanten and werkorders, but not facturen.
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $response = $this->getJson('/api/customers/'.$customer->id)->assertOk();
        $response->assertJsonMissingPath('invoices')->assertJsonMissingPath('orders');
        $response->assertJsonPath('work_orders.0.number', 'WO-Jansen');
    }

    public function test_a_seller_without_offertes_alle_sees_only_the_own_quotes(): void
    {
        $customer = $this->customerWithDocuments('Jansen');
        $role = new Role;
        $role->forceFill(['key' => 'verkoper', 'name' => 'Verkoper', 'kind' => 'medewerker', 'rights' => ['offertes.volledig', 'offertes.versturen', 'klanten.volledig'], 'locked' => false, 'is_default' => false])->save();
        $seller = User::factory()->withRole('verkoper')->withTwoFactor()->create();
        $own = new Quote;
        $own->forceFill(['number' => 'OF-eigen', 'status' => Quote::DRAFT, 'title' => 'Eigen', 'owner_id' => $seller->id, 'customer_id' => $customer->id, 'customer' => ['name' => 'Jansen'], 'customer_name' => 'Jansen', 'vat_breakdown' => [], 'quote_date' => '2026-12-02', 'valid_until' => '2026-12-31'])->save();

        // The quote of the helper has no owner, so only the seller's own quote shows; no work orders or invoices without those rights.
        $this->actingAs($seller);
        $response = $this->getJson('/api/customers/'.$customer->id)->assertOk()->assertJsonCount(1, 'quotes')->assertJsonPath('quotes.0.number', 'OF-eigen');
        $response->assertJsonMissingPath('work_orders')->assertJsonMissingPath('invoices');
    }

    public function test_v065_the_card_lists_the_latest_ten_orders_newest_first(): void
    {
        $customer = $this->customerWithDocuments('Jansen');
        foreach (range(10, 20) as $day) {
            $this->order($customer, 'WEB-'.$day, "2026-12-{$day} 10:00:00+00");
        }

        $this->actingAs(User::factory()->withRights('klanten.inzien', 'verkooporders.inzien')->create());
        $response = $this->getJson('/api/customers/'.$customer->id)->assertOk();
        $this->assertSame(array_map(static fn (int $day): string => 'WEB-'.$day, range(20, 11)), $response->json('orders.*.number'));
        // The amounts of a job have their own right.
        $response->assertJsonMissingPath('orders.0.total_incl_cents');

        // An archived order is not in the list Bestellingen either.
        WebOrder::query()->where('number', 'WEB-20')->update(['archived_at' => now()]);
        $this->getJson('/api/customers/'.$customer->id)->assertOk()->assertJsonPath('orders.0.number', 'WEB-19');
    }

    public function test_an_unknown_customer_is_404(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/customers/'.Str::uuid())->assertNotFound();
    }

    private function customerWithDocuments(string $name): Customer
    {
        $customer = new Customer;
        $customer->forceFill(['name' => $name])->save();
        $quote = new Quote;
        $quote->forceFill(['number' => 'OF-'.$name, 'status' => Quote::DRAFT, 'title' => 'Tuin', 'customer_id' => $customer->id, 'customer' => ['name' => $name], 'customer_name' => $name, 'vat_breakdown' => [], 'quote_date' => '2026-12-01', 'valid_until' => '2026-12-31'])->save();
        $workOrder = new WorkOrder;
        $workOrder->forceFill(['number' => 'WO-'.$name, 'status' => WorkOrder::OPEN, 'title' => 'Aanleg', 'customer_id' => $customer->id, 'customer' => ['name' => $name], 'data' => ['kind' => 'test'], 'planned_date' => '2026-12-20'])->save();
        $invoice = new Invoice;
        $invoice->forceFill(['number' => 'F-'.$name, 'status' => Invoice::FINAL, 'kind' => Invoice::INVOICE, 'source' => 'handmatig', 'customer_id' => $customer->id, 'customer' => ['name' => $name], 'customer_name' => $name, 'vat_breakdown' => [], 'invoice_date' => '2026-12-01', 'due_date' => '2026-12-15', 'total_cents' => 12100])->save();

        $this->order($customer, 'WEB-'.$name);

        return $customer;
    }

    private function order(Customer $customer, string $number, string $createdAt = '2026-12-03 10:00:00+00'): void
    {
        $order = new WebOrder;
        $order->forceFill([
            'number' => $number, 'customer_id' => $customer->id, 'customer_group' => 'particulier', 'payment_method' => 'rekening', 'name' => $customer->name, 'email' => 'jan@example.nl', 'shipping_method' => 'dpd', 'prices_excl' => false,
            'address' => ['name' => $customer->name], 'excl_cents' => 1000, 'vat_cents' => 210, 'total_incl_cents' => 1210, 'status' => WebOrder::NEW, 'created_at' => $createdAt,
        ])->save();
    }

    public function test_contract_of_the_card_with_a_concept_invoice(): void
    {
        $customer = $this->customerWithDocuments('Jansen');
        // A day later than the other invoice, so the order of the list is fixed.
        $invoice = new Invoice;
        $invoice->forceFill(['number' => null, 'status' => Invoice::DRAFT, 'kind' => Invoice::INVOICE, 'source' => 'handmatig', 'customer_id' => $customer->id, 'customer' => ['name' => 'Jansen'], 'customer_name' => 'Jansen', 'vat_breakdown' => [], 'invoice_date' => '2026-12-02', 'due_date' => '2026-12-15', 'total_cents' => 5000])->save();

        $this->actingAs(User::factory()->admin()->create());
        $this->assertContract('customer-card-admin', $this->getJson('/api/customers/'.$customer->id));
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->assertContract('customer-card-installer', $this->getJson('/api/customers/'.$customer->id));
    }
}
