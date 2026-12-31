<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The conversation of an aanvraag (Melding: TAK-0626, ADR 0193): every mail that came in and every reply that went out,
 * with the files that came along (encrypted with APP_KEY, stored as text like the photo of an aanvraag; never read
 * `content` in a list). Only adds, so the previous version still runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inquiry_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('inquiry_id')->constrained('inquiries')->cascadeOnDelete();
            $table->string('direction', 3);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 150)->default('');
            $table->string('email', 254)->default('');
            $table->string('subject', 255)->default('');
            $table->text('body');
            $table->string('status', 12);
            $table->string('error', 255)->nullable();
            $table->boolean('automatic')->default(false);
            // What Microsoft calls this mail and its conversation, and the SHA-256 of the Message-ID: the same mail arrives once.
            $table->string('graph_id', 512)->nullable();
            $table->string('conversation_id', 255)->nullable();
            $table->char('message_key', 64)->nullable();
            $table->timestampTz('sent_at');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'message_key']);
            $table->index(['tenant_id', 'inquiry_id', 'sent_at']);
            $table->index(['tenant_id', 'conversation_id']);
            $table->index('user_id');
            $table->index('inquiry_id');
        });
        DB::statement("ALTER TABLE inquiry_messages ADD CONSTRAINT inquiry_messages_direction_check CHECK (direction IN ('in', 'uit'))");
        DB::statement("ALTER TABLE inquiry_messages ADD CONSTRAINT inquiry_messages_status_check CHECK (status IN ('ontvangen', 'wacht', 'verzonden', 'mislukt'))");

        Schema::create('inquiry_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('inquiry_message_id')->constrained('inquiry_messages')->cascadeOnDelete();
            $table->string('name', 200);
            $table->integer('size_bytes');
            $table->text('content');
            $table->timestampsTz();

            $table->index(['tenant_id', 'inquiry_message_id']);
            $table->index('inquiry_message_id');
        });

        foreach (['inquiry_messages', 'inquiry_files'] as $name) {
            DB::statement("ALTER TABLE {$name} ENABLE ROW LEVEL SECURITY");
            DB::statement("CREATE POLICY tenant_isolation ON {$name} USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiry_files');
        Schema::dropIfExists('inquiry_messages');
    }
};
