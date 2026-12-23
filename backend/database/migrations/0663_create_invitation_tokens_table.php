<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An own token table for invitations (Melding: TAK-0392), next to `password_reset_tokens` for the recovery links. A
 * framework table like that one: no tenant_id, keyed by the address, which is unique over all accounts.
 *
 * Open invitations move along, so a link that is already in a mailbox keeps working: the rows of accounts that still
 * have to choose their first password. Only adds; the previous version keeps reading the old table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitation_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestampTz('created_at')->nullable();
        });
        DB::statement('INSERT INTO invitation_tokens (email, token, created_at)
            SELECT t.email, t.token, t.created_at FROM password_reset_tokens t
            JOIN users u ON u.email = t.email AND u.must_change_password');
    }

    public function down(): void
    {
        Schema::dropIfExists('invitation_tokens');
    }
};
