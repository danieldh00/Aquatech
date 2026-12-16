<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supplier contact persons get a separate mobile number; `phone` stays the direct line (TAK-0091).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_contacts', function (Blueprint $table) {
            $table->string('mobile', 40)->default('');
        });
    }
};
