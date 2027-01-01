<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Our own delivery locations (Melding: TAK-0651): where suppliers deliver, with the working days a customer waits extra
 * when the goods pass there. Every one counts as our own warehouse. The address of the company profile becomes the first.
 * A purchase order remembers its location, a supplier its default. Only adds, so the previous version keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_locations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('name', 80);
            $table->string('street', 120);
            $table->string('postcode', 12)->default('');
            $table->string('city', 80);
            $table->string('country', 2)->default('NL');
            $table->string('contact_name', 80)->default('');
            $table->string('contact_phone', 40)->default('');
            $table->smallInteger('extra_work_days')->default(0);
            $table->boolean('is_default')->default(false);
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();

            $table->index('tenant_id');
        });
        DB::statement('ALTER TABLE delivery_locations ADD CONSTRAINT delivery_locations_days_check CHECK (extra_work_days BETWEEN 0 AND 60)');
        DB::statement('ALTER TABLE delivery_locations ADD CONSTRAINT delivery_locations_default_check CHECK (NOT is_default OR archived_at IS NULL)');
        DB::statement('CREATE UNIQUE INDEX delivery_locations_default_unique ON delivery_locations (tenant_id) WHERE is_default');
        DB::statement('CREATE UNIQUE INDEX delivery_locations_name_unique ON delivery_locations (tenant_id, lower(name)) WHERE archived_at IS NULL');
        DB::statement('ALTER TABLE delivery_locations ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON delivery_locations USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");

        Schema::table('suppliers', function (Blueprint $table) {
            $table->foreignUuid('delivery_location_id')->nullable()->constrained('delivery_locations')->nullOnDelete();
        });
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignUuid('delivery_location_id')->nullable()->constrained('delivery_locations')->nullOnDelete();
        });

        $this->firstLocations();
    }

    public function down(): void
    {
        Schema::table('purchase_orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('delivery_location_id'));
        Schema::table('suppliers', fn (Blueprint $table) => $table->dropConstrainedForeignId('delivery_location_id'));
        Schema::dropIfExists('delivery_locations');
    }

    /** The address of the company profile as the first location, and the open orders to our warehouse point at it. */
    private function firstLocations(): void
    {
        foreach (DB::table('settings')->where('key', 'quoteProfile')->get(['tenant_id', 'value']) as $row) {
            $profile = is_string($row->value) ? json_decode($row->value, true) : null;
            $address = is_array($profile) && is_string($profile['address'] ?? null) ? $profile['address'] : '';
            $parts = array_values(array_filter(array_map('trim', preg_split('/\r?\n|,/', $address) ?: []), static fn (string $part): bool => $part !== ''));
            $last = $parts === [] ? '' : $parts[count($parts) - 1];
            $place = preg_match('/^(\d{4}\s?[A-Za-z]{2})\s+(.+)$/', $last, $match) === 1;
            if (count($parts) < 2) {
                continue;
            }
            $name = is_array($profile) && is_string($profile['companyName'] ?? null) ? trim($profile['companyName']) : '';
            $id = (string) Str::uuid7();
            $now = CarbonImmutable::now();
            DB::table('delivery_locations')->insert([
                'id' => $id, 'tenant_id' => $row->tenant_id, 'name' => mb_substr($name !== '' ? $name : 'AquaTech Service', 0, 80), 'street' => mb_substr($parts[0], 0, 120),
                'postcode' => $place ? mb_strtoupper($match[1]) : '', 'city' => mb_substr($place ? $match[2] : $last, 0, 80), 'country' => 'NL',
                'extra_work_days' => 0, 'is_default' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('purchase_orders')->where('tenant_id', $row->tenant_id)->where('delivery_kind', 'magazijn')
                ->whereIn('status', ['concept', 'besteld', 'deels_ontvangen'])->update(['delivery_location_id' => $id]);
        }
    }
};
