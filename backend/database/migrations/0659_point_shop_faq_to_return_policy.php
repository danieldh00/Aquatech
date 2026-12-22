<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The answer about returns on the page "Veelgestelde vragen" named the page Herroepingsrecht, which becomes a part of the
 * page about shipping and returns (ADR 0173, Melding: TAK-0372). It now names the footer link, which always goes to the
 * right text. Only the sentence of migration 0645 changes; an answer the owner rewrote stays as it is.
 */
return new class extends Migration
{
    private const string OLD = 'Alle details en het modelformulier staan op de pagina Herroepingsrecht.';

    private const string NEW = 'Alle details en het modelformulier vind je via Retourbeleid onderaan elke pagina.';

    public function up(): void
    {
        $this->swap(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->swap(self::NEW, self::OLD);
    }

    private function swap(string $from, string $to): void
    {
        foreach (['draft', 'published'] as $column) {
            DB::update("UPDATE shop_content SET {$column} = replace({$column}::text, ?, ?)::jsonb WHERE key = 'page:veelgestelde-vragen' AND position(? in {$column}::text) > 0", [$from, $to, $from]);
        }
    }
};
