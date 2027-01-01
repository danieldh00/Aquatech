<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PDFs of articles are visible in the webshop by default (Melding: TAK-0644).
 * - `publish_pending`: waits for PendingDocuments, which rebuilds the PDF and makes it visible. Every PDF that is
 *   hidden now gets it once; a PDF that is added later never does.
 * - `public_problem`: why a PDF could not be made visible. Empty = nothing went wrong.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('article_documents', function (Blueprint $table) {
            $table->boolean('publish_pending')->default(false);
            $table->string('public_problem', 300)->default('');
        });
        DB::table('article_documents')->where('public', false)->update(['publish_pending' => true]);
    }

    public function down(): void
    {
        Schema::table('article_documents', function (Blueprint $table) {
            $table->dropColumn(['publish_pending', 'public_problem']);
        });
    }
};
