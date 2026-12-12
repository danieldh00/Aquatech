<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quotes (domain Quotes, ADR 0070). A quote gets its number when it is made (`<prefix><year>-0001`, never reused,
 * also not after deleting: deleting is soft). Money in whole cents; the totals are stored when the quote is saved.
 * After an acceptance (by the customer through the public link, or by staff) the quote is locked: the evidence is in
 * `acceptance` with a hash of the accepted content.
 *
 * The public link: only the SHA-256 of the token is stored (`share_hash`), plus the token encrypted with the app key so
 * staff can show the link again. A token taken over from the old app keeps its hash, so old links keep working.
 *
 * Plan and owner are plain links: plans live in a later block (planner, 0570); their foreign key follows there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('number', 40);
            $table->string('status', 20)->default('concept');
            $table->string('title', 200)->default('');
            $table->foreignUuid('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->jsonb('customer');
            $table->string('customer_name', 200)->default('');
            $table->boolean('delivery_same')->default(true);
            $table->string('delivery_address', 400)->nullable();
            $table->date('quote_date');
            $table->date('valid_until');
            $table->string('reference', 120)->nullable();
            $table->text('intro')->nullable();
            $table->text('terms')->nullable();
            $table->text('internal_note')->nullable();
            $table->string('discount_type', 10)->default('pct');
            $table->integer('discount_bp')->default(0);
            $table->bigInteger('discount_cents')->default(0);
            $table->string('discount_note', 120)->nullable();
            $table->smallInteger('payment_days')->nullable();
            $table->string('language', 2)->default('nl');
            $table->boolean('vat_reverse_charge')->default(false);
            $table->string('layout', 20)->default('specificatie');
            $table->boolean('deposit_on')->default(false);
            $table->string('deposit_type', 10)->default('pct');
            $table->integer('deposit_bp')->default(3000);
            $table->bigInteger('deposit_cents')->default(0);
            $table->uuid('plan_id')->nullable();
            $table->string('plan_title', 200)->nullable();
            $table->bigInteger('subtotal_cents')->default(0);
            $table->bigInteger('discount_total_cents')->default(0);
            $table->bigInteger('excl_cents')->default(0);
            $table->bigInteger('vat_cents')->default(0);
            $table->bigInteger('total_cents')->default(0);
            $table->jsonb('vat_breakdown');
            $table->string('share_hash', 64)->nullable();
            $table->text('share_token_sealed')->nullable();
            $table->timestampTz('shared_at')->nullable();
            $table->timestampTz('viewed_at')->nullable();
            $table->timestampTz('last_viewed_at')->nullable();
            $table->integer('view_count')->default(0);
            $table->timestampTz('sent_at')->nullable();
            $table->string('sent_to', 400)->nullable();
            $table->string('send_error', 500)->nullable();
            $table->timestampTz('responded_at')->nullable();
            $table->jsonb('acceptance')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampTz('deleted_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'updated_at']);
            $table->index(['tenant_id', 'owner_id', 'updated_at']);
            $table->index(['tenant_id', 'customer_id']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'plan_id']);
        });

        DB::statement("ALTER TABLE quotes ADD CONSTRAINT quotes_status_check CHECK (status IN ('concept', 'verzonden', 'akkoord', 'afgewezen'))");
        DB::statement("ALTER TABLE quotes ADD CONSTRAINT quotes_discount_check CHECK (discount_type IN ('pct', 'amount') AND discount_bp BETWEEN 0 AND 10000 AND discount_cents >= 0)");
        DB::statement("ALTER TABLE quotes ADD CONSTRAINT quotes_deposit_check CHECK (deposit_type IN ('pct', 'amount') AND deposit_bp BETWEEN 0 AND 10000 AND deposit_cents >= 0)");
        DB::statement("ALTER TABLE quotes ADD CONSTRAINT quotes_language_check CHECK (language IN ('nl', 'en'))");
        DB::statement("ALTER TABLE quotes ADD CONSTRAINT quotes_layout_check CHECK (layout IN ('specificatie', 'totaal'))");
        DB::statement("ALTER TABLE quotes ADD CONSTRAINT quotes_customer_object CHECK (jsonb_typeof(customer) = 'object')");
        // The token is the only secret of the public link: unique over all organisations.
        DB::statement('CREATE UNIQUE INDEX quotes_share_hash ON quotes (share_hash) WHERE share_hash IS NOT NULL');

        Schema::create('quote_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('quote_id')->constrained('quotes')->cascadeOnDelete();
            $table->smallInteger('position');
            // Stable key within the quote: the customer chooses options by it, and the acceptance names them.
            $table->string('line_key', 40);
            $table->string('section', 12)->default('overig');
            $table->foreignUuid('article_id')->nullable()->constrained('articles')->nullOnDelete();
            $table->string('code', 40)->nullable();
            $table->string('description', 500);
            // Quantity in hundredths, price per unit excl. VAT in cents.
            $table->integer('quantity_hundredths');
            $table->string('unit', 12)->nullable();
            $table->bigInteger('unit_price_cents');
            $table->bigInteger('amount_cents');
            $table->smallInteger('vat_rate');
            $table->boolean('optional')->default(false);
            $table->boolean('selected')->default(false);
            // Internal note (never to the customer) and whether staff checked it.
            $table->string('note', 300)->nullable();
            $table->boolean('note_checked')->default(false);

            $table->unique(['quote_id', 'line_key']);
            $table->index(['tenant_id', 'quote_id', 'position']);
        });

        DB::statement('ALTER TABLE quote_lines ADD CONSTRAINT quote_lines_vat_check CHECK (vat_rate IN (0, 9, 21))');
        DB::statement("ALTER TABLE quote_lines ADD CONSTRAINT quote_lines_section_check CHECK (section IN ('materiaal', 'arbeid', 'overig'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_lines');
        Schema::dropIfExists('quotes');
    }
};
