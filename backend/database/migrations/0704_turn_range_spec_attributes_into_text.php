<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Takes the attribute type "bereik" (range) out again (Melding: TAK-0640). An attribute of that type becomes a text, with every
 * value and category default as the screen showed it: ["1800", "5400"] is "1.800 - 5.400 liter per uur". Nothing is lost.
 */
return new class extends Migration
{
    private const string OTHERS = "'getal', 'keuzelijst', 'janee', 'tekst'";

    public function up(): void
    {
        foreach (DB::table('spec_attributes')->where('type', 'bereik')->get(['id', 'unit']) as $attribute) {
            foreach (['article_spec_values' => 'values', 'category_spec_attributes' => 'default_values'] as $table => $column) {
                foreach (DB::table($table)->where('spec_attribute_id', $attribute->id)->whereNotNull($column)->get(['id', $column]) as $row) {
                    $numbers = is_string($row->{$column}) ? json_decode($row->{$column}, true) : null;
                    $numbers = is_array($numbers) ? array_values(array_filter($numbers, is_string(...))) : [];
                    if ($numbers !== []) {
                        DB::table($table)->where('id', $row->id)->update([$column => json_encode([$this->shown($numbers, is_string($attribute->unit) ? $attribute->unit : '')], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
                    }
                }
            }
            DB::table('spec_attributes')->where('id', $attribute->id)->update(['type' => 'tekst']);
        }
        $this->allow(self::OTHERS);
    }

    /** Allows the type again. The texts stay texts. */
    public function down(): void
    {
        $this->allow(self::OTHERS.", 'bereik'");
    }

    /** @param  list<string>  $numbers  decimals with a point, the lowest first */
    private function shown(array $numbers, string $unit): string
    {
        $dutch = array_map(static function (string $number): string {
            [$whole, $fraction] = array_pad(explode('.', ltrim($number, '-'), 2), 2, '');

            return (str_starts_with($number, '-') ? '-' : '').strrev(implode('.', str_split(strrev($whole), 3))).($fraction === '' ? '' : ','.$fraction);
        }, $numbers);
        $between = array_any($dutch, static fn (string $number): bool => str_starts_with($number, '-')) ? ' tot ' : ' - ';

        return trim(implode($between, $dutch).' '.$unit);
    }

    private function allow(string $types): void
    {
        DB::statement('ALTER TABLE spec_attributes DROP CONSTRAINT spec_attributes_type_check');
        DB::statement("ALTER TABLE spec_attributes ADD CONSTRAINT spec_attributes_type_check CHECK (type IN ({$types}) AND (multiple = false OR type = 'keuzelijst'))");
    }
};
