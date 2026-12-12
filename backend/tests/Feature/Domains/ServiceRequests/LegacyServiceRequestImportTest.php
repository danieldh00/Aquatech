<?php

namespace Tests\Feature\Domains\ServiceRequests;

use App\Domains\Klanten\Customer;
use App\Domains\ServiceRequests\Season\SeasonReminderSettings;
use App\Domains\ServiceRequests\ServiceRequest;
use App\Domains\ServiceRequests\ServiceRequestPhoto;
use App\Domains\ServiceRequests\ServiceRequests;
use App\Domains\Settings\Legacy\ParkedSettings;
use App\Domains\Settings\Settings;
use App\Domains\WorkOrders\LegacyWorkOrderImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/** Taking the meldingen of the old app over (ADR 0100): numbers, statuses, links and photos with the old key. */
final class LegacyServiceRequestImportTest extends TestCase
{
    use RefreshDatabase;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f101';

    private const string REQUEST = '0193a1c2-7d4e-7f00-8a00-00000000c001';

    private const string PHOTO = '0193a1c2-7d4e-7f00-8a00-00000000c101';

    private string $customerId;

    protected function setUp(): void
    {
        parent::setUp();
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jan Tuin'])->save();
        $this->customerId = $customer->id;

        config(['database.legacy_schema' => 'oude_melding_test']);
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA oude_melding_test;
            CREATE TABLE oude_melding_test.tenants (id uuid primary key, slug text, environment text, parent_id uuid, created_at timestamptz);
            CREATE TABLE oude_melding_test.service_requests (id uuid, tenant_id uuid, number text, customer_id uuid, customer_name text, kind text, urgent bigint,
                subject text, description text, address text, phone text, email text, preferred text, installation_id uuid, status text, reply text, note text,
                handled_by uuid, handled_by_name text, work_order_id uuid, created_at timestamptz, updated_at timestamptz);
            CREATE TABLE oude_melding_test.service_request_photos (id uuid, tenant_id uuid, request_id uuid, mime text, width bigint, height bigint, size bigint,
                image text, thumb text, created_at timestamptz);
            SQL);
        DB::table('oude_melding_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);
        DB::table('oude_melding_test.service_requests')->insert([
            'id' => self::REQUEST, 'tenant_id' => self::OLD_TENANT, 'number' => 'M-2026-0007', 'customer_id' => $this->customerId, 'customer_name' => 'Jan Tuin',
            'kind' => 'onderhoud', 'urgent' => 1, 'subject' => 'Voorjaarsbeurt', 'description' => 'Graag de installatie nalopen.', 'address' => 'Dorpsstraat 1',
            'phone' => '', 'email' => 'jan@example.com', 'preferred' => '', 'installation_id' => '0193a1c2-7d4e-7f00-8a00-00000000ffff', 'status' => 'in_behandeling',
            'reply' => 'We bellen u.', 'note' => 'intern', 'handled_by' => null, 'handled_by_name' => 'Piet', 'work_order_id' => null,
            'created_at' => '2026-03-01T09:00:00Z', 'updated_at' => '2026-03-02T09:00:00Z',
        ]);
    }

    public function test_auto_waits_for_the_work_orders_then_takes_over_and_waits_for_the_key(): void
    {
        $key = random_bytes(32);
        $context = self::OLD_TENANT.':melding-foto:'.self::PHOTO.':';
        DB::table('oude_melding_test.service_request_photos')->insert([
            'id' => self::PHOTO, 'tenant_id' => self::OLD_TENANT, 'request_id' => self::REQUEST, 'mime' => 'image/png', 'width' => 2, 'height' => 2, 'size' => 11,
            'image' => LegacyWorkOrderImport::sealFile('beeld-bytes', $key, $context.'beeld'), 'thumb' => LegacyWorkOrderImport::sealFile('mini-bytes', $key, $context.'mini'),
            'created_at' => '2026-03-01T09:01:00Z',
        ]);
        config(['database.legacy_master_key_file' => '']);

        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(0, ServiceRequest::query()->count());

        (new Settings)->set('workOrdersImport', ['at' => now()->toIso8601String()]);
        $this->import(['--auto' => true])->assertSuccessful()->expectsOutputToContain('hoofdsleutel');
        $item = ServiceRequest::query()->sole();
        $this->assertSame(['M-2026-0007', 'onderhoud', true, 'in_behandeling', $this->customerId, null, 'intern'],
            [$item->number, $item->kind, $item->urgent, $item->status, $item->customer_id, $item->installation_id, $item->note]);
        $this->assertSame(0, ServiceRequestPhoto::query()->count());
        $this->assertFalse((new Settings)->isStored('serviceRequestsImport'), 'runs again at the next start');

        $keyFile = tempnam(sys_get_temp_dir(), 'sleutel');
        file_put_contents($keyFile, bin2hex($key));
        config(['database.legacy_master_key_file' => $keyFile]);
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(1, ServiceRequest::query()->count());
        $this->assertSame('mini-bytes', app(ServiceRequests::class)->photoFile($item, self::PHOTO, true)['bytes'] ?? null);
        $this->assertTrue((new Settings)->isStored('serviceRequestsImport'));
        unlink($keyFile);
    }

    public function test_the_season_reminders_and_who_had_them_come_along(): void
    {
        DB::unprepared('CREATE TABLE oude_melding_test.season_reminders_sent (tenant_id uuid, user_id uuid, reminder_key text, year bigint, sent_at timestamptz)');
        DB::table('oude_melding_test.season_reminders_sent')->insert([
            ['tenant_id' => self::OLD_TENANT, 'user_id' => $this->customerId, 'reminder_key' => 'voorjaar', 'year' => 2026, 'sent_at' => '2026-03-15T08:00:00Z'],
            ['tenant_id' => self::OLD_TENANT, 'user_id' => '0193a1c2-7d4e-7f00-8a00-00000000eeee', 'reminder_key' => 'voorjaar', 'year' => 2026, 'sent_at' => '2026-03-15T08:00:00Z'],
        ]);
        (new Settings)->set(ParkedSettings::KEY, ['values' => ['seasonReminders' => ['enabled' => true, 'items' => [
            ['key' => 'voorjaar', 'title' => 'Opstarten', 'month' => 4, 'day' => 1, 'text' => 'Tijd om op te starten.'],
        ]]]]);

        $this->import([])->assertSuccessful();
        $this->assertSame([['key' => 'voorjaar', 'title' => 'Opstarten', 'month' => 4, 'day' => 1, 'text' => 'Tijd om op te starten.']], app(SeasonReminderSettings::class)->items());
        $this->assertSame(1, DB::table('season_reminders_sent')->where('customer_id', $this->customerId)->where('year', 2026)->count());

        // A second run keeps the stored reminders and adds nothing twice.
        app(SeasonReminderSettings::class)->save([['key' => 'eigen', 'title' => 'Eigen', 'month' => 5, 'day' => 1, 'text' => '']]);
        $this->import([])->assertSuccessful();
        $this->assertSame('eigen', app(SeasonReminderSettings::class)->items()[0]['key']);
        $this->assertSame(1, DB::table('season_reminders_sent')->count());
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->import(['--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, ServiceRequest::query()->count());
    }

    /** @param  array<string, mixed>  $options */
    private function import(array $options): PendingCommand
    {
        $command = $this->artisan('meldingen:import-oud', $options);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
