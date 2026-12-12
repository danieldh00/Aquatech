<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payment reminders and dunning letters (ADR 0053): per invoice and step one row, so nothing is ever sent twice.
 * `verstuurd` = the mail went to the queue, `overgeslagen` = not sent on purpose (with the reason), `mislukt` = the
 * queue gave up on the mail. A paid or credited invoice simply drops out of the round.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_reminders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->string('step_key', 20);
            $table->string('status', 12)->default('verstuurd');
            $table->timestampTz('sent_at');
            $table->string('sent_to', 254)->nullable();
            $table->string('reason', 300)->nullable();
            $table->smallInteger('days_overdue')->default(0);

            $table->unique(['tenant_id', 'invoice_id', 'step_key']);
        });

        DB::statement("ALTER TABLE invoice_reminders ADD CONSTRAINT invoice_reminders_step_check CHECK (step_key IN ('herinnering', 'aanmaning', 'laatste_aanmaning'))");
        DB::statement("ALTER TABLE invoice_reminders ADD CONSTRAINT invoice_reminders_status_check CHECK (status IN ('verstuurd', 'overgeslagen', 'mislukt'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_reminders');
    }
};
