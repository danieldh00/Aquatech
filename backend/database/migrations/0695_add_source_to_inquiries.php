<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Where the visitor came from, for an aanvraag of the contact form of aquatechservice.nl (Melding: TAK-0635). Only adds, so the previous version still runs. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inquiries', static function (Blueprint $table): void {
            $table->string('source', 20)->nullable();
            $table->string('campaign', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('inquiries', static function (Blueprint $table): void {
            $table->dropColumn(['source', 'campaign']);
        });
    }
};
