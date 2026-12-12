<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery terms of an article for the webshop (ADR 0083, from stock_items in the old app):
 * - delivery_rules: the delivery methods allowed per quantity, [{method: dpd|eigen|pallet, min_qty, max_qty|null}]
 *   in the base unit; empty = no rules of its own (a sub-article then follows its group, then the category);
 * - lead_days_min / lead_days_max: an own indicative lead time in days that goes before everything else; both empty
 *   or both filled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->jsonb('delivery_rules')->default('[]');
            $table->smallInteger('lead_days_min')->nullable();
            $table->smallInteger('lead_days_max')->nullable();
        });
        DB::statement('alter table articles add constraint articles_lead_days_check check ((lead_days_min is null and lead_days_max is null) or (lead_days_min between 0 and 365 and lead_days_max between lead_days_min and 365))');
        DB::statement("alter table articles add constraint articles_delivery_rules_check check (jsonb_typeof(delivery_rules) = 'array')");
    }

    public function down(): void
    {
        DB::statement('alter table articles drop constraint if exists articles_delivery_rules_check');
        DB::statement('alter table articles drop constraint if exists articles_lead_days_check');
        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn(['delivery_rules', 'lead_days_min', 'lead_days_max']);
        });
    }
};
