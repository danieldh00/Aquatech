<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The linked Microsoft account of a user (Melding: TAK-0574): the Entra tenant and object id identify it, the name is
 * only shown. Only adds empty columns, so the previous version still runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('microsoft_tenant_id')->nullable();
            $table->uuid('microsoft_object_id')->nullable();
            $table->string('microsoft_account')->nullable();
            $table->timestampTz('microsoft_linked_at')->nullable();
            $table->unique(['tenant_id', 'microsoft_tenant_id', 'microsoft_object_id'], 'users_microsoft_account_unique');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_microsoft_account_unique');
            $table->dropColumn(['microsoft_tenant_id', 'microsoft_object_id', 'microsoft_account', 'microsoft_linked_at']);
        });
    }
};
