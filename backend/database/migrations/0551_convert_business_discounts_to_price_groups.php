<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Moves the old business discounts into Prijsafspraken (ADR 0150, Melding: TAK-0043), so every business customer
 * keeps the price it had:
 *
 * - the discounts per category for business customers (shop_category_discounts) become rules of group Basis
 *   (a rule Basis already has stays);
 * - a wholesale customer with a fixed wholesale discount X% gets group "Groothandel X%": X% on every main category,
 *   and on a category with a higher category discount that discount (the old price was the highest of the two);
 * - every other business customer without a group gets group Basis.
 *
 * An own business price of an article needs no conversion: it already is the article exception for all business
 * customers. Customers that already have a group are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            $this->convert(self::text($tenantId));
        }
    }

    private function convert(string $tenantId): void
    {
        $customers = DB::table('customers')->where('tenant_id', $tenantId)->where('customer_group', 'zakelijk')->whereNull('price_group_id');
        if (! $customers->exists()) {
            return;
        }

        $discounts = [];
        foreach (DB::table('shop_category_discounts')->where('tenant_id', $tenantId)->where('discount_bp', '>', 0)->get(['category_id', 'discount_bp']) as $row) {
            $discounts[self::text($row->category_id)] = min(9000, self::number($row->discount_bp));
        }

        $basis = $this->group($tenantId, 'Basis');
        $taken = DB::table('price_group_rules')->where('price_group_id', $basis)->pluck('category_id')->map(fn (mixed $id): string => self::text($id))->flip()->all();
        $rules = [];
        foreach ($discounts as $categoryId => $discountBp) {
            if (! isset($taken[$categoryId])) {
                $rules[$categoryId] = -$discountBp;
            }
        }
        $this->insertRules($tenantId, $basis, $rules);

        $wholesale = (clone $customers)->where('wholesale', true)->where('wholesale_discount_bp', '>', 0)
            ->select('wholesale_discount_bp')->distinct()->pluck('wholesale_discount_bp');
        if ($wholesale->isNotEmpty()) {
            $mainCategories = DB::table('item_categories')->where('tenant_id', $tenantId)->whereNull('parent_id')->pluck('id')->map(fn (mixed $id): string => self::text($id))->all();
            foreach ($wholesale as $value) {
                $discountBp = min(9000, self::number($value));
                $group = $this->group($tenantId, 'Groothandel '.$this->percent($discountBp).'%');
                $groupRules = [];
                foreach ($mainCategories as $categoryId) {
                    $groupRules[$categoryId] = -$discountBp;
                }
                foreach ($discounts as $categoryId => $categoryBp) {
                    $groupRules[$categoryId] = -max($categoryBp, $discountBp);
                }
                if (! DB::table('price_group_rules')->where('price_group_id', $group)->exists()) {
                    $this->insertRules($tenantId, $group, $groupRules);
                }
                (clone $customers)->where('wholesale', true)->where('wholesale_discount_bp', $value)->update(['price_group_id' => $group]);
            }
        }

        (clone $customers)->update(['price_group_id' => $basis]);
    }

    /** The id of the group with this name (case-insensitive), created at the end of the list when it is missing. */
    private function group(string $tenantId, string $name): string
    {
        $found = DB::table('price_groups')->where('tenant_id', $tenantId)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->value('id');
        if ($found !== null) {
            return self::text($found);
        }
        $id = (string) Str::uuid();
        $sort = self::number(DB::table('price_groups')->where('tenant_id', $tenantId)->max('sort')) + 1;
        DB::table('price_groups')->insert(['id' => $id, 'tenant_id' => $tenantId, 'name' => $name, 'sort' => $sort, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    /**
     * @param  array<string, int>  $rules  signed basis points by category id
     */
    private function insertRules(string $tenantId, string $groupId, array $rules): void
    {
        $now = now();
        $rows = [];
        foreach ($rules as $categoryId => $adjustmentBp) {
            $rows[] = ['id' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'price_group_id' => $groupId, 'category_id' => $categoryId,
                'adjustment_bp' => $adjustmentBp, 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('price_group_rules')->insert($chunk);
        }
    }

    /** Basis points as a Dutch percentage without trailing zeros: 1250 = "12,5". */
    private function percent(int $basisPoints): string
    {
        return str_replace('.', ',', rtrim(rtrim(number_format($basisPoints / 100, 2, '.', ''), '0'), '.'));
    }

    /** A database value as text (ids come back as strings). */
    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** A database value as a whole number. */
    private static function number(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    public function down(): void
    {
        // The groups and the customers in them may have been changed since; nothing is taken back.
    }
};
