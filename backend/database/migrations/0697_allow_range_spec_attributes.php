<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The attribute type "bereik" (range), Melding: TAK-0640. Only widens the check, so the previous version keeps working. No value
 * changes here: joining a minimum and a maximum is done by an admin, after a preview.
 */
return new class extends Migration
{
    private const string OTHERS = "'getal', 'keuzelijst', 'janee', 'tekst'";

    public function up(): void
    {
        $this->allow(self::OTHERS.", 'bereik'");
    }

    /** Fails while a range attribute exists: its values have no place in the old types. */
    public function down(): void
    {
        $this->allow(self::OTHERS);
    }

    private function allow(string $types): void
    {
        DB::statement('ALTER TABLE spec_attributes DROP CONSTRAINT spec_attributes_type_check');
        DB::statement("ALTER TABLE spec_attributes ADD CONSTRAINT spec_attributes_type_check CHECK (type IN ({$types}) AND (multiple = false OR type = 'keuzelijst'))");
    }
};
