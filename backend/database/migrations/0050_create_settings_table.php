<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Settings of the organisation, one row per key (Beheer > Instellingen, Modules, Kleuren, Documentopmaak).
 * A missing row means the default from App\Domains\Settings\SettingsRegistry. Secrets are stored encrypted
 * inside the jsonb value ({"enc": "..."}), never in plain text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('key', 80);
            $table->jsonb('value');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
