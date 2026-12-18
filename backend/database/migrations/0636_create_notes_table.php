<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Own tasks and notes of a staff member, made in the mobile app (Melding: TAK-0036): a short text (typed or spoken),
 * optionally a photo, optionally a date, and ticked off when done. Only the author sees them. Picture and thumbnail are
 * encrypted (APP_KEY) and stored as text, like the photos of a work order; never read them in a list. Only adds, so the
 * previous version still runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 8);
            $table->string('body', 2000);
            $table->date('due_on')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->string('photo_mime', 20)->nullable();
            $table->text('photo')->nullable();
            $table->text('photo_thumb')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'user_id', 'done_at', 'created_at']);
        });
        DB::statement("ALTER TABLE notes ADD CONSTRAINT notes_values_check CHECK (kind IN ('taak', 'notitie') AND (photo_mime IS NULL OR photo_mime IN ('image/jpeg', 'image/png', 'image/webp')))");
    }

    public function down(): void
    {
        Schema::dropIfExists('notes');
    }
};
