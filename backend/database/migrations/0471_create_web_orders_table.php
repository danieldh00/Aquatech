<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Webshop orders (domain Webshop, ADR 0046). The shop places them through the webshop API; prices are always
 * computed by the API (ShopPricer), never taken from the shop. Money in whole cents, the number is WEB-<year>-0001
 * per tenant. A guest order has no customer, only the SHA-256 of its access token.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('number', 20);
            $table->foreignUuid('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('customer_group', 20);
            $table->boolean('wholesale')->default(false);
            $table->string('status', 20)->default('nieuw');
            $table->string('payment_method', 20);
            $table->string('pay_status', 20)->nullable();
            $table->string('name', 160);
            $table->string('email', 254);
            $table->string('phone', 40)->nullable();
            $table->jsonb('address');
            $table->jsonb('billing_address')->nullable();
            $table->string('shipping_method', 20);
            $table->integer('shipping_excl_cents')->default(0);
            $table->integer('shipping_vat_cents')->default(0);
            $table->boolean('prices_excl');
            $table->bigInteger('excl_cents');
            $table->bigInteger('vat_cents');
            $table->bigInteger('total_incl_cents');
            $table->string('note', 1000)->nullable();
            $table->char('guest_token_hash', 64)->nullable()->unique();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'created_at']);
            $table->index(['tenant_id', 'customer_id', 'created_at']);
            $table->index(['tenant_id', 'status', 'created_at']);
        });

        DB::statement("ALTER TABLE web_orders ADD CONSTRAINT web_orders_status_check CHECK (status IN ('nieuw', 'verzonden', 'geannuleerd'))");
        DB::statement("ALTER TABLE web_orders ADD CONSTRAINT web_orders_payment_check CHECK (payment_method IN ('online', 'rekening'))");
        DB::statement("ALTER TABLE web_orders ADD CONSTRAINT web_orders_pay_status_check CHECK (pay_status IS NULL OR pay_status IN ('open', 'betaald', 'mislukt', 'verlopen'))");
        DB::statement('ALTER TABLE web_orders ADD CONSTRAINT web_orders_amounts_check CHECK (shipping_excl_cents >= 0 AND shipping_vat_cents >= 0 AND total_incl_cents >= 0)');
        // A guest order has a token and no customer, never both (a deleted customer leaves neither).
        DB::statement('ALTER TABLE web_orders ADD CONSTRAINT web_orders_owner_check CHECK (customer_id IS NULL OR guest_token_hash IS NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('web_orders');
    }
};
