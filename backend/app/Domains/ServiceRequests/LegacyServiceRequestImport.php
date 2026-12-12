<?php

namespace App\Domains\ServiceRequests;

use App\Domains\ServiceRequests\Season\SeasonReminderSettings;
use App\Domains\Settings\Legacy\ParkedSettings;
use App\Domains\Settings\Settings;
use App\Domains\WorkOrders\LegacyWorkOrderImport;
use App\Domains\WorkOrders\WorkOrderPhotos;
use App\Support\Legacy\LegacySchema;
use App\Support\Legacy\LegacyValue;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Takes the meldingen of the old app over (ADR 0090), with the same ids, numbers and statuses. Customer, installation,
 * handler and work order keep their link when they are here already; otherwise the link becomes empty. The photos are
 * sealed with the master key of the old app: without it they wait (`photos_waiting`) and the caller runs again.
 */
final class LegacyServiceRequestImport
{
    public function __construct(private readonly Tenancy $tenancy, private readonly ParkedSettings $parked, private readonly Settings $settings) {}

    /**
     * @return array<string, int>
     */
    public function run(LegacySchema $legacy, string $legacyTenantId, bool $dryRun = false, ?string $masterKey = null): array
    {
        $counts = ['requests' => 0, 'requests_existing' => 0, 'photos' => 0, 'photos_existing' => 0, 'photos_unreadable' => 0, 'photos_waiting' => 0, 'season_items' => 0, 'season_sent' => 0];
        $tenantId = $this->tenancy->id();
        DB::beginTransaction();
        try {
            if ($legacy->has('service_requests')) {
                $requests = $this->importRequests($legacy, $legacyTenantId, $tenantId, $counts);
                $this->importPhotos($legacy, $legacyTenantId, $tenantId, $requests, $masterKey, $counts);
            }
            $this->importSeason($legacy, $legacyTenantId, $tenantId, $counts);
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $counts;
    }

    /**
     * @param  array<string, int>  $counts
     * @return array<string, true> ids of every melding that is here now
     */
    private function importRequests(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array &$counts): array
    {
        $here = self::idSet(DB::table('service_requests')->where('tenant_id', $tenantId)->pluck('id')->all());
        $customers = self::idSet(DB::table('customers')->where('tenant_id', $tenantId)->pluck('id')->all());
        $workOrders = self::idSet(DB::table('work_orders')->where('tenant_id', $tenantId)->pluck('id')->all());
        $users = self::idSet(DB::table('users')->pluck('id')->all());
        $rows = [];
        foreach ($legacy->table('service_requests')->where('tenant_id', $legacyTenantId)->orderBy('created_at')
            ->get(['id', 'number', 'customer_id', 'customer_name', 'kind', 'urgent', 'subject', 'description', 'address', 'phone', 'email', 'preferred',
                'installation_id', 'status', 'reply', 'note', 'handled_by', 'handled_by_name', 'work_order_id', 'created_at', 'updated_at']) as $old) {
            $id = LegacyValue::id($old->id);
            if (isset($here[$id])) {
                $counts['requests_existing']++;

                continue;
            }
            $kind = is_string($old->kind) && isset(ServiceRequest::KINDS[$old->kind]) ? $old->kind : 'storing';
            $status = is_string($old->status) && isset(ServiceRequest::STATUSES[$old->status]) ? $old->status : 'nieuw';
            $link = static fn (mixed $value, array $known): ?string => isset($known[LegacyValue::id($value)]) ? LegacyValue::id($value) : null;
            $created = LegacyValue::moment($old->created_at) ?? now();
            $rows[] = [
                'id' => $id, 'tenant_id' => $tenantId, 'number' => LegacyValue::text($old->number, 20),
                'customer_id' => $link($old->customer_id, $customers), 'customer_name' => LegacyValue::text($old->customer_name, 200),
                'kind' => $kind, 'urgent' => $kind !== 'overig' && LegacyValue::flag($old->urgent),
                'subject' => LegacyValue::text($old->subject, 200), 'description' => LegacyValue::text($old->description, 4000),
                'address' => LegacyValue::text($old->address, 400), 'phone' => LegacyValue::text($old->phone, 40), 'email' => LegacyValue::text($old->email, 200),
                'preferred' => LegacyValue::text($old->preferred, 300), 'installation_id' => $link($old->installation_id, $workOrders),
                'status' => $status, 'reply' => LegacyValue::text($old->reply, 4000), 'note' => LegacyValue::text($old->note, 4000),
                'handled_by' => $link($old->handled_by, $users), 'handled_by_name' => LegacyValue::text($old->handled_by_name, 200),
                'work_order_id' => $link($old->work_order_id, $workOrders),
                'created_at' => $created, 'updated_at' => LegacyValue::moment($old->updated_at) ?? $created,
            ];
            $here[$id] = true;
            $counts['requests']++;
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('service_requests')->insert($chunk);
        }

        return $here;
    }

    /**
     * Seizoensherinneringen (ADR 0092): the reminders from the old setting (only when nothing is set here yet), and who
     * already had which reminder in which year, so nobody gets a second mail after the switch. An old account id is
     * the id of its customer card here; a row without customer card is left out.
     *
     * @param  array<string, int>  $counts
     */
    private function importSeason(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array &$counts): void
    {
        $old = $this->parked->value('seasonReminders');
        if (! $this->settings->isStored(SeasonReminderSettings::SETTING) && is_array($old) && is_array($old['items'] ?? null)) {
            $items = SeasonReminderSettings::clean($old['items']);
            $this->settings->set(SeasonReminderSettings::SETTING, ['items' => $items]);
            $counts['season_items'] = count($items);
        }
        if (! $legacy->has('season_reminders_sent')) {
            return;
        }
        $customers = self::idSet(DB::table('customers')->where('tenant_id', $tenantId)->pluck('id')->all());
        $rows = [];
        foreach ($legacy->table('season_reminders_sent')->where('tenant_id', $legacyTenantId)->get(['user_id', 'reminder_key', 'year', 'sent_at']) as $old) {
            $customerId = LegacyValue::id($old->user_id);
            $key = LegacyValue::text($old->reminder_key, 30);
            if (! isset($customers[$customerId]) || $key === '' || ! is_numeric($old->year)) {
                continue;
            }
            $rows[] = [
                'id' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'customer_id' => $customerId, 'reminder_key' => $key, 'year' => (int) $old->year,
                'skipped' => false, 'sent_at' => LegacyValue::moment($old->sent_at) ?? now(),
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            $counts['season_sent'] += DB::table('season_reminders_sent')->insertOrIgnore($chunk);
        }
    }

    /**
     * @param  array<string, true>  $requests
     * @param  array<string, int>  $counts
     */
    private function importPhotos(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array $requests, ?string $masterKey, array &$counts): void
    {
        if (! $legacy->has('service_request_photos')) {
            return;
        }
        $here = self::idSet(DB::table('service_request_photos')->where('tenant_id', $tenantId)->pluck('id')->all());
        $ids = $legacy->table('service_request_photos')->where('tenant_id', $legacyTenantId)->orderBy('created_at')->pluck('id')->all();
        foreach (array_chunk($ids, 20) as $chunk) {
            $rows = [];
            foreach ($legacy->table('service_request_photos')->where('tenant_id', $legacyTenantId)->whereIn('id', $chunk)
                ->get(['id', 'request_id', 'mime', 'width', 'height', 'image', 'thumb', 'created_at']) as $old) {
                $id = LegacyValue::id($old->id);
                $requestId = LegacyValue::id($old->request_id);
                if (isset($here[$id])) {
                    $counts['photos_existing']++;

                    continue;
                }
                if (! isset($requests[$requestId]) || ! is_string($old->mime) || ! in_array($old->mime, WorkOrderPhotos::MIMES, true)) {
                    continue;
                }
                if ($masterKey === null) {
                    $counts['photos_waiting']++;

                    continue;
                }
                $context = $legacyTenantId.':melding-foto:'.$id.':';
                $image = is_string($old->image) ? LegacyWorkOrderImport::openFile($old->image, $masterKey, $context.'beeld') : null;
                $thumb = is_string($old->thumb) ? LegacyWorkOrderImport::openFile($old->thumb, $masterKey, $context.'mini') : null;
                if ($image === null || $thumb === null) {
                    $counts['photos_unreadable']++;

                    continue;
                }
                $created = LegacyValue::moment($old->created_at) ?? now();
                $rows[] = [
                    'id' => $id, 'tenant_id' => $tenantId, 'request_id' => $requestId, 'mime' => $old->mime,
                    'width' => is_numeric($old->width) ? (int) $old->width : 0, 'height' => is_numeric($old->height) ? (int) $old->height : 0, 'size_bytes' => strlen($image),
                    'image' => Crypt::encryptString($image), 'thumb' => Crypt::encryptString($thumb), 'created_at' => $created, 'updated_at' => $created,
                ];
                $here[$id] = true;
                $counts['photos']++;
            }
            if ($rows !== []) {
                DB::table('service_request_photos')->insert($rows);
            }
        }
    }

    /**
     * @param  array<mixed>  $ids
     * @return array<string, true>
     */
    private static function idSet(array $ids): array
    {
        $set = [];
        foreach ($ids as $id) {
            if (is_string($id)) {
                $set[$id] = true;
            }
        }

        return $set;
    }
}
