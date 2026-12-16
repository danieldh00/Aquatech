<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Supplier contact persons get a separate mobile number; `phone` stays the direct line (TAK-0091) and
 * the role Logistiek is allowed. The previous app version still reads every row; only the allowed roles grow.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_contacts', function (Blueprint $table) {
            $table->string('mobile', 40)->default('');
        });
        // Role Logistiek joins the list (the old check refuses it).
        DB::statement('alter table supplier_contacts drop constraint supplier_contacts_role_check');
        DB::statement("alter table supplier_contacts add constraint supplier_contacts_role_check check (role in ('inkoop', 'verkoop', 'administratie', 'logistiek', 'overig'))");
    }

    public function down(): void
    {
        DB::statement("update supplier_contacts set role = 'overig' where role = 'logistiek'");
        DB::statement('alter table supplier_contacts drop constraint supplier_contacts_role_check');
        DB::statement("alter table supplier_contacts add constraint supplier_contacts_role_check check (role in ('inkoop', 'verkoop', 'administratie', 'overig'))");
        Schema::table('supplier_contacts', function (Blueprint $table) {
            $table->dropColumn('mobile');
        });
    }
};
