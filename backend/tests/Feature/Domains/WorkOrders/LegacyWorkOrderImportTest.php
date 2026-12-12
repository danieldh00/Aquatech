<?php

namespace Tests\Feature\Domains\WorkOrders;

use App\Domains\Mail\LegacyMailImport;
use App\Domains\Settings\Settings;
use App\Domains\WorkOrders\LegacyWorkOrderImport;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderHour;
use App\Domains\WorkOrders\WorkOrderMaterial;
use App\Domains\WorkOrders\WorkOrderPhoto;
use App\Domains\WorkOrders\WorkOrderPhotos;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\TestCase;

/** werkorders:import-oud reads a fake old schema in the transaction of the test, so nothing is left behind. */
final class LegacyWorkOrderImportTest extends TestCase
{
    use RefreshDatabase;
    use StockTestHelpers;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f001';

    private const string WORK_ORDER = '0193a1c2-7d4e-7f00-8a00-00000000aa01';

    private const string LOST_ORDER = '0193a1c2-7d4e-7f00-8a00-00000000aa09';

    private const string PHOTO = '0193a1c2-7d4e-7f00-8a00-00000000e001';

    private const string GONE_USER = '0193a1c2-7d4e-7f00-8a00-0000000099ee';

    private string $userId = '';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.legacy_schema' => 'oude_app_test']);
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA oude_app_test;
            CREATE TABLE oude_app_test.tenants (id uuid PRIMARY KEY, slug text, environment text, parent_id uuid, created_at timestamptz);
            CREATE TABLE oude_app_test.work_orders (id uuid, tenant_id uuid, owner_id uuid, quote_id uuid, plan_id uuid, number text, status text, title text, address text,
                planned_date text, assignee_id uuid, data text, created_at timestamptz, updated_at timestamptz, deleted_at timestamptz);
            CREATE TABLE oude_app_test.work_order_hours (id uuid, tenant_id uuid, work_order_id uuid, user_id uuid, user_name text, work_date text, start_time text, end_time text,
                break_minutes bigint, minutes bigint, kind text, step_id text, note text, client_id text, created_by uuid, created_at timestamptz, updated_at timestamptz);
            CREATE TABLE oude_app_test.work_order_materials (id uuid, tenant_id uuid, work_order_id uuid, user_id uuid, user_name text, used_on text, code text, description text,
                unit text, qty numeric, note text, client_id text, stock_movement_id uuid, created_by uuid, created_at timestamptz, updated_at timestamptz);
            SQL);
        DB::table('oude_app_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);
        $this->userId = (string) User::factory()->create()->id;
        $this->article('KBI.20.12', 150);
        $data = [
            'customer' => ['name' => 'Fam. Test', 'address' => 'Dorpsstraat 1, 1234 AB Ergens'],
            'startTime' => '08:00', 'days' => 2, 'internalNote' => 'intern',
            'steps' => [['id' => 's1', 'title' => 'Sleuven graven', 'hours' => 4, 'done' => true, 'actualHours' => 5]],
            'materials' => [['code' => 'KBI.20.12', 'description' => 'Koppeling', 'unit' => 'st', 'qty' => 3], ['code' => 'ONBEKEND', 'qty' => 1]],
            'report' => ['notes' => 'Klaar', 'completedOn' => '2026-11-03', 'signedBy' => 'Klant'],
        ];
        DB::table('oude_app_test.work_orders')->insert([
            'id' => self::WORK_ORDER, 'tenant_id' => self::OLD_TENANT, 'owner_id' => $this->userId, 'quote_id' => null, 'plan_id' => null, 'number' => 'WO-2026-0007',
            'status' => 'gereed', 'title' => 'Aanleg tuin', 'address' => '', 'planned_date' => '2026-11-02', 'assignee_id' => self::GONE_USER,
            'data' => json_encode($data), 'created_at' => '2026-10-20T09:00:00Z', 'updated_at' => '2026-11-03T16:00:00Z', 'deleted_at' => null,
        ]);
        DB::table('oude_app_test.work_order_hours')->insert([
            $this->oldHour('0193a1c2-7d4e-7f00-8a00-00000000b001', self::WORK_ORDER, 240),
            $this->oldHour('0193a1c2-7d4e-7f00-8a00-00000000b002', self::LOST_ORDER, 60),
        ]);
        DB::table('oude_app_test.work_order_materials')->insert([
            'id' => '0193a1c2-7d4e-7f00-8a00-00000000c001', 'tenant_id' => self::OLD_TENANT, 'work_order_id' => self::WORK_ORDER, 'user_id' => $this->userId,
            'user_name' => 'Monteur', 'used_on' => '2026-11-02', 'code' => 'kbi.20.12', 'description' => 'Koppeling', 'unit' => 'st', 'qty' => 2.5, 'note' => '',
            'client_id' => 'm1', 'stock_movement_id' => '0193a1c2-7d4e-7f00-8a00-00000000d001', 'created_by' => $this->userId,
            'created_at' => '2026-11-02T12:00:00Z', 'updated_at' => '2026-11-02T12:00:00Z',
        ]);
    }

    public function test_dry_run_counts_without_writing(): void
    {
        $this->import(['--dry-run' => true])->assertSuccessful()->expectsOutputToContain('Proefrun');

        $this->assertSame(0, WorkOrder::query()->count());
    }

    public function test_imports_work_orders_hours_and_material(): void
    {
        $this->import()->assertSuccessful();

        $workOrder = WorkOrder::query()->whereKey(self::WORK_ORDER)->sole();
        $this->assertSame('WO-2026-0007', $workOrder->number);
        $this->assertSame('gereed', $workOrder->status);
        $this->assertSame($this->userId, $workOrder->owner_id);
        $this->assertNull($workOrder->assignee_id, 'a user that is not here is dropped');
        $this->assertSame('Fam. Test', $workOrder->customer_name);
        $this->assertSame('Dorpsstraat 1, 1234 AB Ergens', $workOrder->address);
        $this->assertSame(2, $workOrder->days);
        $this->assertSame('intern', $workOrder->internal_note);

        $hour = WorkOrderHour::query()->sole();
        $this->assertSame(240, $hour->minutes);
        $this->assertSame(self::WORK_ORDER, $hour->work_order_id);

        $material = WorkOrderMaterial::query()->sole();
        $this->assertSame(250, $material->quantity_hundredths);
        $this->assertNotNull($material->article_id);
        $this->assertSame(25000, $material->stock_booked, 'booked in the old app: marked so it is not booked twice');
    }

    public function test_a_second_run_keeps_changes_made_in_the_new_app(): void
    {
        $this->import()->assertSuccessful();
        WorkOrder::query()->whereKey(self::WORK_ORDER)->update(['title' => 'Nieuw']);

        $this->import()->assertSuccessful();

        $this->assertSame('Nieuw', WorkOrder::query()->whereKey(self::WORK_ORDER)->sole()->title);
        $this->assertSame(1, WorkOrderHour::query()->count());
        $this->assertSame(1, WorkOrderMaterial::query()->count());
    }

    public function test_auto_waits_for_customers_and_stock_and_runs_once(): void
    {
        $settings = new Settings;
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(0, WorkOrder::query()->count());

        $settings->set('customersImport', ['at' => now()->toIso8601String()]);
        $settings->set('stockImport', ['at' => now()->toIso8601String()]);
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertTrue((new Settings)->isStored('workOrdersImport'));
        $this->assertSame(1, WorkOrder::query()->count());

        WorkOrder::query()->delete();
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(0, WorkOrder::query()->count());
    }

    public function test_appointment_link_and_photos_come_along_with_the_old_key(): void
    {
        $key = random_bytes(32);
        $token = 'oudeAfspraakLinkToken_0123456789abcd';
        $this->oldAppointmentAndPhoto($key, $token);
        $keyFile = tempnam(sys_get_temp_dir(), 'sleutel');
        file_put_contents($keyFile, bin2hex($key));

        $this->import(['--sleutelbestand' => $keyFile])->assertSuccessful();

        $workOrder = WorkOrder::query()->whereKey(self::WORK_ORDER)->sole();
        $this->assertSame(hash('sha256', $token), $workOrder->share_hash);
        $this->assertSame($token, Crypt::decryptString((string) $workOrder->share_token));
        $this->assertSame('klant@example.test', $workOrder->sent_to);
        $this->assertCount(1, $workOrder->appointment);
        $this->assertSame('bevestigd', $workOrder->appointment[0]['answer'] ?? null);

        $file = app(WorkOrderPhotos::class)->file(self::PHOTO, false, self::WORK_ORDER);
        $this->assertSame('beeld-bytes', $file['bytes'] ?? null);
        $this->assertSame('mini-bytes', app(WorkOrderPhotos::class)->file(self::PHOTO, true)['bytes'] ?? null);
        unlink($keyFile);
    }

    public function test_auto_without_the_key_keeps_the_link_and_waits_for_the_photos(): void
    {
        $key = random_bytes(32);
        $this->oldAppointmentAndPhoto($key, 'oudeAfspraakLinkToken_0123456789abcd');
        $settings = new Settings;
        $settings->set('customersImport', ['at' => now()->toIso8601String()]);
        $settings->set('stockImport', ['at' => now()->toIso8601String()]);
        config(['database.legacy_master_key_file' => '']);

        $this->import(['--auto' => true])->assertSuccessful()->expectsOutputToContain('hoofdsleutel');

        $workOrder = WorkOrder::query()->whereKey(self::WORK_ORDER)->sole();
        $this->assertNotNull($workOrder->share_hash, 'the customer link keeps working without the key');
        $this->assertNull($workOrder->share_token);
        $this->assertSame(0, WorkOrderPhoto::query()->count());
        $this->assertFalse((new Settings)->isStored('workOrdersImport'), 'runs again at the next start');

        $keyFile = tempnam(sys_get_temp_dir(), 'sleutel');
        file_put_contents($keyFile, base64_encode($key));
        config(['database.legacy_master_key_file' => $keyFile]);
        $this->import(['--auto' => true])->assertSuccessful();

        $this->assertSame(1, WorkOrderPhoto::query()->count());
        $this->assertNotNull(WorkOrder::query()->whereKey(self::WORK_ORDER)->sole()->share_token, 'the token follows once the key is there');
        $this->assertTrue((new Settings)->isStored('workOrdersImport'));
        unlink($keyFile);
    }

    private function oldAppointmentAndPhoto(string $key, string $token): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE oude_app_test.work_orders ADD COLUMN share_hash text, ADD COLUMN share_token text, ADD COLUMN shared_at timestamptz,
                ADD COLUMN viewed_at timestamptz, ADD COLUMN sent_at timestamptz, ADD COLUMN sent_to text, ADD COLUMN appointment text;
            CREATE TABLE oude_app_test.work_order_photos (id uuid, tenant_id uuid, work_order_id uuid, uploaded_by uuid, kind text, caption text, customer_visible bigint,
                mime text, width bigint, height bigint, size bigint, taken_at timestamptz, image text, thumb text, created_at timestamptz);
            SQL);
        $log = [['answer' => 'bevestigd', 'name' => 'Klant', 'reason' => '', 'at' => '2026-10-25T10:00:00Z', 'moment' => ['date' => '2026-11-02', 'startTime' => '08:00', 'endTime' => '', 'days' => 2], 'via' => 'link']];
        DB::table('oude_app_test.work_orders')->where('id', self::WORK_ORDER)->update([
            'share_hash' => hash('sha256', $token), 'share_token' => LegacyMailImport::seal($token, $key, self::OLD_TENANT.':afspraaklink:'.self::WORK_ORDER),
            'shared_at' => '2026-10-21T09:00:00Z', 'sent_at' => '2026-10-21T09:00:00Z', 'sent_to' => 'klant@example.test', 'appointment' => json_encode($log),
        ]);
        $context = self::OLD_TENANT.':foto:'.self::PHOTO.':';
        DB::table('oude_app_test.work_order_photos')->insert([
            'id' => self::PHOTO, 'tenant_id' => self::OLD_TENANT, 'work_order_id' => self::WORK_ORDER, 'uploaded_by' => $this->userId, 'kind' => 'voor',
            'caption' => 'Achtertuin', 'customer_visible' => 1, 'mime' => 'image/jpeg', 'width' => 800, 'height' => 600, 'size' => 11, 'taken_at' => null,
            'image' => LegacyWorkOrderImport::sealFile('beeld-bytes', $key, $context.'beeld'), 'thumb' => LegacyWorkOrderImport::sealFile('mini-bytes', $key, $context.'mini'),
            'created_at' => '2026-11-02T12:00:00Z',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function oldHour(string $id, string $workOrderId, int $minutes): array
    {
        return [
            'id' => $id, 'tenant_id' => self::OLD_TENANT, 'work_order_id' => $workOrderId, 'user_id' => $this->userId, 'user_name' => 'Monteur', 'work_date' => '2026-11-02',
            'start_time' => '08:00', 'end_time' => '12:00', 'break_minutes' => 0, 'minutes' => $minutes, 'kind' => 'werk', 'step_id' => 's1', 'note' => '',
            'client_id' => null, 'created_by' => $this->userId, 'created_at' => '2026-11-02T12:00:00Z', 'updated_at' => '2026-11-02T12:00:00Z',
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function import(array $options = []): PendingCommand
    {
        $command = $this->artisan('werkorders:import-oud', $options);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
