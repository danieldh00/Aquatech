<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Webshop terms per article (domain Webshop, ADR 0045): whether it is for sale in the shop, a temporary price change
 * (promo) and the wholesale terms (pack size, minimum, price tiers). Kept apart from `articles`, so the article domain
 * stays free of shop rules. No row = not in the shop.
 *
 * promo_value: signed; basis points for kind `pct` (-1500 = 15% lower), cents excluding VAT for kind `amount`.
 * price_tiers: [{ "min_qty": 10, "discount_bp": 500 }], ascending, at most five.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_article_terms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->boolean('published')->default(false);
            $table->string('promo_kind', 6)->nullable();
            $table->integer('promo_value')->nullable();
            $table->date('promo_from')->nullable();
            $table->date('promo_until')->nullable();
            $table->integer('pack_size')->default(1);
            $table->integer('min_qty')->default(1);
            $table->jsonb('price_tiers')->default('[]');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'article_id']);
        });

        DB::statement("alter table shop_article_terms add constraint shop_article_terms_promo_check check ((promo_kind is null and promo_value is null) or (promo_kind in ('pct', 'amount') and promo_value is not null and promo_value <> 0))");
        DB::statement('alter table shop_article_terms add constraint shop_article_terms_dates_check check (promo_from is null or promo_until is null or promo_until >= promo_from)');
        DB::statement('alter table shop_article_terms add constraint shop_article_terms_terms_check check (pack_size between 1 and 100000 and min_qty between 1 and 100000)');
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_article_terms');
    }
};
