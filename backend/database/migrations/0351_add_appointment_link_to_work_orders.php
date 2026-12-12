<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The appointment link of a work order (ADR 0081): the customer sees the planned moment and confirms it or asks for
 * another one, without an account. Only the SHA-256 of the token is searchable (`share_hash`); the token itself is kept
 * encrypted (`share_token`, APP_KEY) so staff can copy the link again. `appointment` is the log of the answers of the
 * customer (newest last, at most 50): an answer only counts for the moment it was given for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->string('share_hash', 64)->nullable();
            $table->text('share_token')->nullable();
            $table->timestampTz('shared_at')->nullable();
            $table->timestampTz('viewed_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->string('sent_to', 400)->nullable();
            $table->jsonb('appointment')->default(DB::raw("'[]'::jsonb"));
        });
        DB::statement('CREATE UNIQUE INDEX work_orders_share_hash ON work_orders (share_hash) WHERE share_hash IS NOT NULL');
        DB::statement("ALTER TABLE work_orders ADD CONSTRAINT work_orders_appointment_check CHECK (jsonb_typeof(appointment) = 'array')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE work_orders DROP CONSTRAINT IF EXISTS work_orders_appointment_check');
        DB::statement('DROP INDEX IF EXISTS work_orders_share_hash');
        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropColumn(['share_hash', 'share_token', 'shared_at', 'viewed_at', 'sent_at', 'sent_to', 'appointment']);
        });
    }
};
