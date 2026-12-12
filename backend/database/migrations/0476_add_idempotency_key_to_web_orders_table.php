<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Idempotency-Key the shop sent when placing an order (ADR 0090), stored as SHA-256 only. A retry with the same key
 * gives the same order instead of a second one, but only for the same request (SHA-256 over the request); the same key
 * with another request is refused. Unique per tenant where filled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->string('idempotency_key_hash', 64)->nullable();
            $table->string('idempotency_request_hash', 64)->nullable();
        });
        DB::statement('CREATE UNIQUE INDEX web_orders_idempotency_unique ON web_orders (tenant_id, idempotency_key_hash) WHERE idempotency_key_hash IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS web_orders_idempotency_unique');
        Schema::table('web_orders', function (Blueprint $table) {
            $table->dropColumn(['idempotency_key_hash', 'idempotency_request_hash']);
        });
    }
};
