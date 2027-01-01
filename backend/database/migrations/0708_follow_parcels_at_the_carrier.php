<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Parcels are followed at the carrier itself (Melding: TAK-0649): the key of 17TRACK goes, and what 17TRACK said about a
 * number that is not followed yet is worked out again. Changes no table, so the previous version keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->where('key', 'seventeenTrack')->delete();
        DB::statement("UPDATE purchase_order_parcels SET registered_at = NULL, checked_at = NULL, error = CASE
            WHEN number = '' THEN error
            WHEN carrier = '' THEN 'vervoerder'
            WHEN carrier IN ('dhl', 'dhl-express', 'dhl-de', 'dhl-nl', 'dhl-es') THEN ''
            ELSE 'handmatig' END");
    }

    public function down(): void
    {
        // A key that is gone stays gone; the previous version asks for it again.
    }
};
