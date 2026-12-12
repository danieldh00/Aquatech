<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Photos of a work order (ADR 0081): before, during and at delivery. Picture and thumbnail are encrypted (APP_KEY)
 * and stored as text, so they travel with the database back-ups, as in the old application. `customer_visible` decides
 * whether the customer sees the photo in the portal. Never read `image` or `thumb` in a list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_order_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 12)->default('oplevering');
            $table->string('caption', 300)->default('');
            $table->boolean('customer_visible')->default(true);
            $table->string('mime', 20);
            $table->integer('width');
            $table->integer('height');
            $table->integer('size_bytes');
            $table->timestampTz('taken_at')->nullable();
            $table->text('image');
            $table->text('thumb');
            $table->timestampsTz();

            $table->index(['tenant_id', 'work_order_id', 'created_at']);
        });
        DB::statement("ALTER TABLE work_order_photos ADD CONSTRAINT work_order_photos_values_check CHECK (kind IN ('voor', 'tijdens', 'oplevering') AND mime IN ('image/jpeg', 'image/png', 'image/webp'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_photos');
    }
};
