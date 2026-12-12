<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Consents taken over from the old application at the first start (ADR 0065). Such a consent keeps the client_id of
 * the AI app, which the old application signed with its own secret, and is bound to the password the user sets after
 * the switch-over on first use (empty fingerprint until then).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oauth_grants', function (Blueprint $table) {
            $table->timestampTz('imported_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('oauth_grants', function (Blueprint $table) {
            $table->dropColumn('imported_at');
        });
    }
};
