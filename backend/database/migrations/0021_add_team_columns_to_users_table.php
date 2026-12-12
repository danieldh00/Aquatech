<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Users get a role and the fields for user management (ADR 0020). All new columns are nullable or have a
 * default, so the previous version of the application keeps working. Existing accounts become beheerder:
 * until now the only account was the owner.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignUuid('role_id')->nullable()->constrained('roles')->restrictOnDelete();
            $table->timestampTz('disabled_at')->nullable();
            // True from the invitation until the user has chosen a password with the set-password link.
            $table->boolean('must_change_password')->default(false);
            $table->string('phone', 40)->nullable();

            $table->index(['tenant_id', 'role_id']);
        });

        DB::statement(
            "update users set role_id = roles.id from roles
             where roles.tenant_id = users.tenant_id and roles.key = 'beheerder' and users.role_id is null"
        );
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'role_id']);
            $table->dropConstrainedForeignId('role_id');
            $table->dropColumn(['disabled_at', 'must_change_password', 'phone']);
        });
    }
};
