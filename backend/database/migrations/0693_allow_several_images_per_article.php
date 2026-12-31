<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Several pictures per article (Melding: TAK-0634). The one with the lowest `position` is the main picture, so every
 * existing picture becomes the main one. The same picture is kept once per article.
 *
 * A variant without own pictures shows those of its main product. Until now it got a copy: a copy that is still the
 * same picture is removed, so the variant follows its main product from now on and shows the same as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('article_images', function (Blueprint $table) {
            $table->integer('position')->default(0);
            $table->unique(['tenant_id', 'article_id', 'content_hash']);
            // contract: only allows more rows; the previous version still runs.
            $table->dropUnique(['tenant_id', 'article_id']);
        });
        // contract: the shop of the previous version already shows the picture of the main product without a copy. `down()`
        // does not bring the copies back.
        DB::statement(<<<'SQL'
            delete from article_images as copy
            using articles as variant, article_images as original
            where variant.id = copy.article_id
              and original.article_id = variant.group_id
              and original.tenant_id = copy.tenant_id
              and original.content_hash = copy.content_hash
            SQL);
    }

    /** Only the main picture fits in the old table; the variants show the picture of the main product without a copy too. */
    public function down(): void
    {
        DB::statement(<<<'SQL'
            delete from article_images as extra
            using article_images as main
            where main.article_id = extra.article_id
              and (main.position, main.id) < (extra.position, extra.id)
            SQL);
        Schema::table('article_images', function (Blueprint $table) {
            $table->unique(['tenant_id', 'article_id']);
            $table->dropUnique(['tenant_id', 'article_id', 'content_hash']);
            $table->dropColumn('position');
        });
    }
};
