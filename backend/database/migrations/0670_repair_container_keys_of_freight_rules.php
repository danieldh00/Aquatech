<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Saving Inkoop > Vracht gave the two container units a new key made from their name, while the freight rules kept the
 * old key and fell back to the default percentage without a message (Melding: TAK-0525). Rules of an organisation point
 * at the container unit it really has again. The screen keeps the keys from now on.
 */
return new class extends Migration
{
    /** The key of the default units against the one made from their name. */
    private const array KEYS = ['container-40ft' => '40ft-container', 'container-20ft' => '20ft-container'];

    public function up(): void
    {
        foreach (DB::table('freight_settings')->select(['tenant_id', 'units'])->orderBy('id')->get() as $setting) {
            $units = json_decode(is_string($setting->units) ? $setting->units : '[]', true);
            $keys = array_column(is_array($units) ? $units : [], 'key');
            foreach ([self::KEYS, array_flip(self::KEYS)] as $pairs) {
                foreach ($pairs as $missing => $present) {
                    if (in_array($present, $keys, true) && ! in_array($missing, $keys, true)) {
                        DB::table('freight_rules')->where('tenant_id', $setting->tenant_id)->where('unit', $missing)->update(['unit' => $present]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        // Nothing to undo: the old keys pointed at units that no longer exist.
    }
};
