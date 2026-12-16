<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prijsafspraken for business customers (domain Webshop prices, ADR 0150, Melding: TAK-0043):
 * - price_groups: groups the administrator manages (Basis, Installateur S, ...);
 * - price_group_rules: per group and category a signed adjustment in basis points on the gross price
 *   (-1500 = 15% discount, +1000 = 10% surcharge, 0 = explicitly nothing); a sub-category without a row inherits;
 * - customer_price_agreements: custom agreements per customer on a category (discount/surcharge %) or an article
 *   (discount/surcharge % or a fixed net price), with project, valid-until and note;
 * - customers.price_group_id and articles.no_customer_discount ("Geen klantkorting").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('name', 60);
            $table->integer('sort')->default(0);
            $table->timestampsTz();

            $table->index(['tenant_id', 'sort']);
        });
        DB::statement('create unique index price_groups_tenant_name_unique on price_groups (tenant_id, lower(name))');

        Schema::create('price_group_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('price_group_id')->constrained('price_groups')->cascadeOnDelete();
            $table->foreignUuid('category_id')->constrained('item_categories')->cascadeOnDelete();
            $table->integer('adjustment_bp');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'price_group_id', 'category_id']);
        });
        DB::statement('alter table price_group_rules add constraint price_group_rules_bp_check check (adjustment_bp between -9000 and 10000)');

        Schema::create('customer_price_agreements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignUuid('category_id')->nullable()->constrained('item_categories')->cascadeOnDelete();
            $table->foreignUuid('article_id')->nullable()->constrained('articles')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->integer('value_bp')->nullable();
            $table->bigInteger('net_price_cents')->nullable();
            $table->string('project', 120)->nullable();
            $table->date('valid_until')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'customer_id']);
        });
        DB::statement("alter table customer_price_agreements add constraint customer_price_agreements_kind_check check (kind in ('korting', 'opslag', 'netto'))");
        // Exactly one target: a category or an article.
        DB::statement('alter table customer_price_agreements add constraint customer_price_agreements_target_check check ((category_id is null) <> (article_id is null))');
        // A net price only on an article; a percentage within the same bounds as a group rule.
        DB::statement(<<<'SQL'
            alter table customer_price_agreements add constraint customer_price_agreements_value_check check (
                (kind = 'netto' and article_id is not null and net_price_cents > 0 and value_bp is null)
                or (kind = 'korting' and value_bp between 1 and 9000 and net_price_cents is null)
                or (kind = 'opslag' and value_bp between 1 and 10000 and net_price_cents is null)
            )
            SQL);

        Schema::table('customers', function (Blueprint $table) {
            $table->foreignUuid('price_group_id')->nullable()->constrained('price_groups')->nullOnDelete();
            $table->index(['tenant_id', 'price_group_id']);
        });

        Schema::table('articles', function (Blueprint $table) {
            $table->boolean('no_customer_discount')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn('no_customer_discount');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'price_group_id']);
            $table->dropConstrainedForeignId('price_group_id');
        });
        Schema::dropIfExists('customer_price_agreements');
        Schema::dropIfExists('price_group_rules');
        Schema::dropIfExists('price_groups');
    }
};
