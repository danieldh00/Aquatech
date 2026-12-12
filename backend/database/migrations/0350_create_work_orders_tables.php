<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Work orders with their booked hours and material (domain WorkOrders, ADR 0080). A work order comes from an accepted
 * quote, or stands alone (a repair, maintenance, the AI connection). Its number (`WO-<year>-0001`) is never reused:
 * deleting is soft (`deleted_at`), so a deleted work order can come back.
 *
 * The plan of the work (steps, planned material, zones, nozzle settings, delivery report) is one jsonb document per work
 * order, as in the old app: it is edited as a whole on the screen and nothing outside the domain queries into it.
 * The columns the lists, the planning and the links need are real columns.
 *
 * Quantities of material in hundredths (two decimals, as on quotes and invoices). A booked material line remembers which
 * article it took from stock and how much (`stock_article_id`, `stock_booked` in ten-thousandths, ADR 0030), so a change
 * books only the difference.
 *
 * Plan, stock movements, reservations and invoices: the plan lives in a later block (planner, 0570), so `plan_id` is a
 * plain link; stock and invoices taken over from the old app point to work orders before those are here, so their
 * `work_order_id` keeps no foreign key either.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('number', 40);
            $table->string('status', 20)->default('open');
            $table->string('title', 200)->default('');
            $table->foreignUuid('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            // No foreign key: quotes live in their own block (0320) and may land after this one; the domain checks the link.
            $table->uuid('quote_id')->nullable();
            $table->string('quote_number', 40)->nullable();
            $table->uuid('plan_id')->nullable();
            $table->string('plan_title', 200)->nullable();
            // Snapshot of the customer on the work order (name, contact, address, e-mail, phone).
            $table->jsonb('customer');
            $table->string('customer_name', 200)->default('');
            $table->string('address', 400)->default('');
            $table->date('planned_date')->nullable();
            $table->string('start_time', 5)->nullable();
            $table->string('end_time', 5)->nullable();
            $table->smallInteger('days')->default(1);
            // Raised on every save of the document: two screens editing at once get 409 instead of overwriting.
            $table->integer('revision')->default(0);
            $table->string('crew', 200)->default('');
            $table->text('instructions')->default('');
            $table->text('site_notes')->default('');
            // Internal note from the quote: staff only, never to the customer.
            $table->text('internal_note')->default('');
            // design, zones, heads, steps, materials, report.
            $table->jsonb('data');
            $table->timestampTz('archived_at')->nullable();
            $table->timestampTz('deleted_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'updated_at']);
            $table->index(['tenant_id', 'quote_id']);
            $table->index(['tenant_id', 'customer_id']);
            $table->index(['tenant_id', 'planned_date']);
            $table->index(['tenant_id', 'assignee_id', 'planned_date']);
        });
        DB::statement("ALTER TABLE work_orders ADD CONSTRAINT work_orders_status_check CHECK (status IN ('open', 'gepland', 'bezig', 'gereed', 'geannuleerd'))");
        DB::statement('ALTER TABLE work_orders ADD CONSTRAINT work_orders_days_check CHECK (days BETWEEN 1 AND 20)');
        DB::statement("ALTER TABLE work_orders ADD CONSTRAINT work_orders_json_check CHECK (jsonb_typeof(customer) = 'object' AND jsonb_typeof(data) = 'object')");
        // One live work order per quote (a quote can be planned in parts later, but not by accident twice).
        DB::statement('CREATE UNIQUE INDEX work_orders_one_per_quote ON work_orders (tenant_id, quote_id) WHERE quote_id IS NOT NULL AND deleted_at IS NULL');

        Schema::create('work_order_hours', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name', 200)->default('');
            $table->date('work_date');
            $table->string('start_time', 5)->nullable();
            $table->string('end_time', 5)->nullable();
            $table->integer('break_minutes')->default(0);
            $table->integer('minutes');
            $table->string('kind', 12)->default('werk');
            $table->string('step_id', 40)->default('');
            $table->string('note', 500)->default('');
            // Key from the browser: the same line sent twice is stored once.
            $table->string('client_id', 64)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'work_order_id', 'work_date']);
            $table->index(['tenant_id', 'work_date']);
            $table->unique(['tenant_id', 'client_id']);
        });
        DB::statement("ALTER TABLE work_order_hours ADD CONSTRAINT work_order_hours_values_check CHECK (minutes BETWEEN 1 AND 1440 AND break_minutes >= 0 AND kind IN ('werk', 'reistijd', 'meerwerk'))");

        Schema::create('work_order_materials', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name', 200)->default('');
            $table->date('used_on');
            $table->foreignUuid('article_id')->nullable()->constrained('articles')->nullOnDelete();
            $table->string('code', 40)->default('');
            $table->string('description', 500)->default('');
            $table->string('unit', 12)->default('');
            // Positive = used, negative = returned.
            $table->integer('quantity_hundredths');
            $table->string('note', 500)->default('');
            $table->string('client_id', 64)->nullable();
            // What this line took from stock: the article and the quantity in ten-thousandths (0 = nothing).
            $table->uuid('stock_article_id')->nullable();
            $table->bigInteger('stock_booked')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'work_order_id', 'used_on']);
            $table->index(['tenant_id', 'used_on']);
            $table->unique(['tenant_id', 'client_id']);
        });
        DB::statement('ALTER TABLE work_order_materials ADD CONSTRAINT work_order_materials_quantity_check CHECK (quantity_hundredths <> 0 AND abs(quantity_hundredths) <= 10000000)');
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_materials');
        Schema::dropIfExists('work_order_hours');
        Schema::dropIfExists('work_orders');
    }
};
