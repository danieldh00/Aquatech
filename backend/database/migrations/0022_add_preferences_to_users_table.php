<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Taken over from the old app (ADR 0085): the user name (the old sign-in used it; it still works next to the e-mail
 * address, lower case, unique per organisation) and the personal preferences (start page, copy of sent mails, last
 * release seen, season reminders; the screens that use them read this column when their domain is converted).
 * Both nullable, so the previous version of the application keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 60)->nullable();
            $table->jsonb('preferences')->nullable();

            $table->unique(['tenant_id', 'username']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'username']);
            $table->dropColumn(['username', 'preferences']);
        });
    }
};
