<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shipping classes of the webshop (Melding: TAK-0080, ADR 0152): per class a rate excl. VAT, a free-shipping threshold
 * per customer type (empty = never free), whether only pickup is possible and the rule for the Wadden Islands
 * (normaal, toeslag with an amount, or niet = no delivery). The order (`sort`) is the weight: the highest class in a
 * cart sets rate and threshold. New table only, so the previous version is not affected.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_classes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('name', 60);
            $table->integer('sort')->default(0);
            $table->bigInteger('rate_cents')->default(0);
            $table->bigInteger('free_private_cents')->nullable();
            $table->bigInteger('free_business_cents')->nullable();
            $table->bigInteger('free_wholesale_cents')->nullable();
            $table->boolean('pickup_only')->default(false);
            $table->string('island_rule', 10)->default('normaal');
            $table->bigInteger('island_surcharge_cents')->default(0);
            $table->timestampsTz();

            $table->index(['tenant_id', 'sort']);
        });
        DB::statement("alter table shipping_classes add constraint shipping_classes_values_check check (island_rule in ('normaal', 'toeslag', 'niet') and rate_cents >= 0 and island_surcharge_cents >= 0 and coalesce(free_private_cents, 0) >= 0 and coalesce(free_business_cents, 0) >= 0 and coalesce(free_wholesale_cents, 0) >= 0)");
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_classes');
    }
};
