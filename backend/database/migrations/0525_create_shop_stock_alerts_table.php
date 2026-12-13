<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Mail me when it is back" in the shop: a visitor leaves an e-mail address at an article that is out of stock and gets one
 * mail when it can be ordered again. The address is deleted after the mail (or after half a year).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_stock_alerts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->string('email', 200);
            $table->timestampTz('created_at');

            $table->unique(['tenant_id', 'article_id', 'email']);
            $table->index(['tenant_id', 'email']);
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_stock_alerts');
    }
};
