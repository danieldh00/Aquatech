<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Why a payment never counted for its order (a double payment, a payment after cancelling, an amount that changed): its
 * refund needs no credit note (Melding: TAK-0529). Empty for a refund of money that did count.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_order_refunds', function (Blueprint $table) {
            $table->string('uncounted_reason', 20)->nullable();
        });
        // Until now only the note said so; those refunds were never asked by a person or for a return.
        DB::statement(<<<'SQL'
            update web_order_refunds set uncounted_reason = case note
                when 'Dubbele betaling' then 'dubbel' when 'Betaling na annulering' then 'geannuleerd' else 'bedrag' end
            where requested_by is null and web_return_id is null and note in ('Dubbele betaling', 'Betaling na annulering', 'Bedrag klopt niet meer')
            SQL);
        DB::statement("ALTER TABLE web_order_refunds ADD CONSTRAINT web_order_refunds_uncounted_reason_check CHECK (uncounted_reason IN ('dubbel', 'geannuleerd', 'bedrag'))");
    }

    public function down(): void
    {
        Schema::table('web_order_refunds', function (Blueprint $table) {
            $table->dropColumn('uncounted_reason');
        });
    }
};
