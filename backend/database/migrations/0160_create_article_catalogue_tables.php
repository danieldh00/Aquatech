<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The lists articles are sorted by (domain Articles, ADR 0023):
 * - item_categories: own categories in at most three levels;
 * - main_groups (brands) and sub_groups (kinds) for the speaking codes BRAND.KIND.DIAMETER.THREAD;
 * - item_units: the units to choose from;
 * - price_settings: default price factor and rounding, one row per organisation.
 */
return new class extends Migration
{
    /** Units every organisation starts with. */
    private const array UNITS = ['st', 'm', 'rol', 'set', 'doos', 'zak', 'kg', 'l'];

    public function up(): void
    {
        Schema::create('item_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->uuid('parent_id')->nullable();
            $table->smallInteger('level');
            $table->string('name', 120);
            $table->integer('sort')->default(0);
            // Price factor of the category (ADR 0023); only changed through the price settings.
            $table->decimal('price_factor', 8, 4)->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'parent_id']);
        });
        // Self-reference as a separate statement: the primary key must exist before a foreign key can point at it.
        Schema::table('item_categories', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('item_categories');
        });
        DB::statement('alter table item_categories add constraint item_categories_level_check check (level between 1 and 3 and ((level = 1) = (parent_id is null)))');
        DB::statement("create unique index item_categories_name_unique on item_categories (tenant_id, coalesce(parent_id, '00000000-0000-0000-0000-000000000000'::uuid), lower(name))");

        Schema::create('main_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('code', 8);
            $table->string('name', 80);
            $table->integer('sort')->default(0);
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('sub_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            // Empty: a kind without a brand (code KIND.DIAMETER.THREAD).
            $table->foreignUuid('main_group_id')->nullable()->constrained('main_groups');
            $table->string('code', 8);
            $table->string('name', 80);
            $table->integer('sort')->default(0);
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("create unique index sub_groups_code_unique on sub_groups (tenant_id, coalesce(main_group_id, '00000000-0000-0000-0000-000000000000'::uuid), code)");

        Schema::create('item_units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('name', 20);
            $table->timestampsTz();
        });
        DB::statement('create unique index item_units_name_unique on item_units (tenant_id, lower(name))');

        Schema::create('price_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained('tenants');
            $table->decimal('default_factor', 8, 4)->nullable();
            $table->string('rounding_mode', 10)->default('cent');
            $table->string('rounding_direction', 12)->default('dichtstbij');
            $table->timestampsTz();
        });
        DB::statement("alter table price_settings add constraint price_settings_rounding_check check (rounding_mode in ('cent', '0.05', '0.10', '0.50', '1.00', 'x.95', 'x.99') and rounding_direction in ('dichtstbij', 'omhoog'))");

        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            DB::table('price_settings')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (self::UNITS as $unit) {
                DB::table('item_units')->insert([
                    'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'name' => $unit, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('price_settings');
        Schema::dropIfExists('item_units');
        Schema::dropIfExists('sub_groups');
        Schema::dropIfExists('main_groups');
        Schema::dropIfExists('item_categories');
    }
};
