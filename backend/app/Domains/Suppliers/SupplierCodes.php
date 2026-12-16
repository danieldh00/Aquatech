<?php

namespace App\Domains\Suppliers;

use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

/**
 * The supplier code series L0001, L0002, ... (Melding: TAK-0054). A new supplier gets the next free number; a code is
 * unique per organisation, whatever its capitals.
 */
final class SupplierCodes
{
    /**
     * Whether another supplier already uses this code.
     */
    public static function taken(string $code, ?string $exceptId = null): bool
    {
        $query = Supplier::query()->whereRaw('lower(code) = ?', [mb_strtolower($code)]);
        if ($exceptId !== null) {
            $query->whereKeyNot($exceptId);
        }

        return $query->exists();
    }

    /**
     * The next free code: one above the highest L-number, and never one that is taken. Call it inside the transaction
     * that saves the supplier; the lock makes two people who save at the same time get different numbers.
     */
    public static function next(): string
    {
        DB::selectOne('select pg_advisory_xact_lock(hashtext(?))', ['supplier-code:'.app(Tenancy::class)->id()]);
        $highest = 0;
        foreach (Supplier::query()->where('code', '~*', '^L[0-9]+$')->pluck('code') as $code) {
            $highest = max($highest, is_string($code) ? (int) substr($code, 1) : 0);
        }
        $number = $highest + 1;
        while (self::taken(self::format($number))) {
            $number++;
        }

        return self::format($number);
    }

    private static function format(int $number): string
    {
        return 'L'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
