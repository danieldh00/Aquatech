<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What staff enter on a sales order by hand (Verkoop > Bestellingen > Nieuwe bestelling, TAK-0040): the customer's own
 * reference, a contact person, the desired delivery or pickup date, an internal note and the original message
 * (WhatsApp, mail) pasted in. Only for staff, never shown to the customer. Only adds, so the previous version still
 * reads the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->string('customer_reference', 80)->nullable();
            $table->string('contact_person', 120)->nullable();
            $table->date('desired_on')->nullable();
            $table->text('internal_note')->nullable();
            $table->text('source_message')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('web_orders', function (Blueprint $table) {
            $table->dropColumn(['customer_reference', 'contact_person', 'desired_on', 'internal_note', 'source_message']);
        });
    }
};
