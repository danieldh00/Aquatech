<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Photos of a melding (ADR 0090): picture and thumbnail encrypted (APP_KEY) and stored as text, like the photos of a
 * work order. Never read `image` or `thumb` in a list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_request_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('request_id')->constrained('service_requests')->cascadeOnDelete();
            $table->string('mime', 20);
            $table->integer('width');
            $table->integer('height');
            $table->integer('size_bytes');
            $table->text('image');
            $table->text('thumb');
            $table->timestampsTz();

            $table->index(['tenant_id', 'request_id', 'created_at']);
        });
        DB::statement("ALTER TABLE service_request_photos ADD CONSTRAINT service_request_photos_mime_check CHECK (mime IN ('image/jpeg', 'image/png', 'image/webp'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('service_request_photos');
    }
};
