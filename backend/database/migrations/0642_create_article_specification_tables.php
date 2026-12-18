<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Structured technical specifications (Melding: TAK-0160, TAK-0162):
 * - spec_attributes: an attribute ("kenmerk") with a type (getal, keuzelijst, janee, tekst), a unit and, for a choice
 *   list, the allowed choices and whether more than one may be chosen. Reused across categories.
 * - category_spec_attributes: which attributes a category has, in which order, whether required, and the webshop filter
 *   settings. A subcategory inherits the rows of its parents; an own row for the same attribute overrides them.
 * - article_spec_values: the value(s) of an article for an attribute, as a list of texts (a number is stored as a plain
 *   decimal with a point). The value of an article group is the default for its sub-articles.
 * Only adds tables, so the previous version keeps working; the free list articles.specifications stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spec_attributes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('name', 80);
            $table->string('type', 12);
            $table->string('unit', 20)->default('');
            $table->jsonb('choices')->default('[]');
            $table->boolean('multiple')->default(false);
            $table->timestampsTz();

            $table->index(['tenant_id', 'name']);
        });
        DB::statement("ALTER TABLE spec_attributes ADD CONSTRAINT spec_attributes_type_check CHECK (type IN ('getal', 'keuzelijst', 'janee', 'tekst') AND (multiple = false OR type = 'keuzelijst'))");
        DB::statement('CREATE UNIQUE INDEX spec_attributes_name_unique ON spec_attributes (tenant_id, lower(name), lower(unit))');

        Schema::create('category_spec_attributes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('category_id')->constrained('item_categories')->cascadeOnDelete();
            $table->foreignUuid('spec_attribute_id')->constrained('spec_attributes')->cascadeOnDelete();
            $table->integer('position')->default(0);
            $table->boolean('required')->default(false);
            // Webshop filter (TAK-0162): shown as filter, its place, and for a number "range" (van-tot) or "steps" of filter_step.
            $table->boolean('filter')->default(false);
            $table->integer('filter_position')->default(0);
            $table->string('filter_mode', 8)->default('range');
            $table->decimal('filter_step', 14, 4)->nullable();
            $table->timestampsTz();

            $table->unique(['category_id', 'spec_attribute_id']);
            $table->index(['tenant_id', 'category_id']);
            $table->index(['tenant_id', 'spec_attribute_id']);
        });
        DB::statement("ALTER TABLE category_spec_attributes ADD CONSTRAINT category_spec_attributes_filter_check CHECK (filter_mode IN ('range', 'steps') AND (filter_mode = 'range' OR filter_step > 0))");

        Schema::create('article_spec_values', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignUuid('spec_attribute_id')->constrained('spec_attributes')->cascadeOnDelete();
            $table->jsonb('values');
            $table->timestampsTz();

            $table->unique(['article_id', 'spec_attribute_id']);
            $table->index(['tenant_id', 'article_id']);
            $table->index(['tenant_id', 'spec_attribute_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_spec_values');
        Schema::dropIfExists('category_spec_attributes');
        Schema::dropIfExists('spec_attributes');
    }
};
