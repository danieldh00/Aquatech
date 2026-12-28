<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Follow-up of an invoice: handed over on paper instead of mailed, and no payment reminder until a day. Also why the
 * last mail of a web order or an appointment never left, like `send_error` of quotes and invoices (Melding: TAK-0540).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', static function (Blueprint $table): void {
            $table->timestampTz('handed_over_at')->nullable();
            $table->date('no_reminder_until')->nullable();
        });
        foreach (['web_orders', 'work_orders'] as $name) {
            Schema::table($name, static function (Blueprint $table): void {
                $table->text('mail_error')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('invoices', static function (Blueprint $table): void {
            $table->dropColumn(['handed_over_at', 'no_reminder_until']);
        });
        foreach (['web_orders', 'work_orders'] as $name) {
            Schema::table($name, static function (Blueprint $table): void {
                $table->dropColumn('mail_error');
            });
        }
    }
};
