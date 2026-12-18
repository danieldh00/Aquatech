<?php

namespace App\Domains\WorkOrders;

use App\Domains\Mail\LegacyMailImport;
use App\Domains\Stock\LegacyStockImport;
use App\Support\Legacy\LegacyLinks;
use App\Support\Legacy\LegacySchema;
use App\Support\Legacy\LegacyValue;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Takes the work orders of the old app over (ADR 0080), with their booked hours and used material. The ids stay the
 * same (stock movements, reservations and invoices of the old app point at them). The document (steps, material,
 * zones, report) is converted from the old field names and cleaned by WorkOrderData. A link to a user, customer or
 * article that is not here is dropped and counted.
 *
 * Material that the old app booked off the stock (it has a stock movement) is marked as booked, so a later change in
 * the new app books only the difference; the stock itself comes with the stock import. Links that had to wait for the
 * work orders (reservations, stock movements and invoices that came over first) are filled at the end (Melding: TAK-0199).
 * The appointment link (hash, moments, answers) and the photos come along too (ADR 0081): the old link keeps working
 * because only its SHA-256 is looked up. The token itself and the photos are sealed with the master key of the old
 * app; without that key the link comes without its token (the office cannot show it again, the customer can still
 * use it) and the photos wait (`photos_waiting`), so the caller runs again once the key is there. Outsourcing is not
 * copied (ADR 0080). Safe to run again: what is here stays.
 */
final class LegacyWorkOrderImport
{
    public function __construct(private readonly Tenancy $tenancy, private readonly LegacyStockImport $stock) {}

    /**
     * @return array<string, int> counts for the report
     */
    public function run(LegacySchema $legacy, string $legacyTenantId, bool $dryRun, ?string $masterKey = null): array
    {
        $counts = [
            'work_orders' => 0, 'work_orders_existing' => 0, 'hours' => 0, 'hours_existing' => 0, 'materials' => 0, 'materials_existing' => 0,
            'users_dropped' => 0, 'customers_dropped' => 0, 'articles_unknown' => 0,
            'links_restored' => 0, 'reservations_restored' => 0, 'appointment_links' => 0, 'appointment_tokens_unreadable' => 0, 'photos' => 0, 'photos_existing' => 0, 'photos_unreadable' => 0, 'photos_waiting' => 0,
        ];
        if (! $legacy->has('work_orders')) {
            return $counts;
        }
        $tenantId = $this->tenancy->id();
        DB::beginTransaction();
        try {
            $users = self::idSet(DB::table('users')->pluck('id')->all());
            $articles = [];
            foreach (DB::table('articles')->where('tenant_id', $tenantId)->where('is_group', false)->get(['id', 'code']) as $article) {
                $articles[mb_strtoupper(LegacyValue::text($article->code, 64))] = LegacyValue::id($article->id);
            }
            $imported = $this->importWorkOrders($legacy, $legacyTenantId, $tenantId, $users, $articles, $counts);
            $this->importHours($legacy, $legacyTenantId, $tenantId, $users, $imported, $counts);
            $this->importMaterials($legacy, $legacyTenantId, $tenantId, $users, $articles, $imported, $counts);
            $this->importAppointments($legacy, $legacyTenantId, $tenantId, $masterKey, $counts);
            $this->importPhotos($legacy, $legacyTenantId, $tenantId, $users, $imported, $masterKey, $counts);
            $counts['links_restored'] = LegacyLinks::restore($legacy, $legacyTenantId, $tenantId);
            $counts['reservations_restored'] = $this->stock->restoreReservations($legacy, $legacyTenantId);
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $counts;
    }

    /**
     * @param  array<string, true>  $users
     * @param  array<string, string>  $articles  code in capitals => article id
     * @param  array<string, int>  $counts
     * @return array<string, true> ids of every work order that is here now (new and existing)
     */
    private function importWorkOrders(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array $users, array $articles, array &$counts): array
    {
        $here = self::idSet(DB::table('work_orders')->where('tenant_id', $tenantId)->pluck('id')->all());
        $customers = self::idSet(DB::table('customers')->where('tenant_id', $tenantId)->pluck('id')->all());
        // A quote or plan that is not here yet gets its link when it comes over (LegacyLinks::restore).
        $quotes = LegacyLinks::existing('quotes', $tenantId);
        $plans = LegacyLinks::existing('plans', $tenantId);
        $columns = ['id', 'owner_id', 'quote_id', 'plan_id', 'number', 'status', 'title', 'address', 'planned_date', 'assignee_id', 'data', 'created_at', 'updated_at', 'deleted_at'];
        if ($legacy->hasColumn('work_orders', 'customer_id')) {
            $columns[] = 'customer_id';
        }
        $rows = [];
        foreach ($legacy->table('work_orders')->where('tenant_id', $legacyTenantId)->orderBy('created_at')->get($columns) as $old) {
            $id = LegacyValue::id($old->id);
            if (isset($here[$id])) {
                $counts['work_orders_existing']++;

                continue;
            }
            $raw = json_decode(is_string($old->data) ? $old->data : '{}', true);
            $raw = is_array($raw) ? $raw : [];
            $customer = is_array($raw['customer'] ?? null) ? $raw['customer'] : [];
            $owner = LegacyValue::id($old->owner_id);
            $assignee = LegacyValue::id($old->assignee_id);
            $customerId = LegacyValue::id($old->customer_id ?? null);
            foreach ([$owner, $assignee] as $user) {
                if ($user !== '' && ! isset($users[$user])) {
                    $counts['users_dropped']++;
                }
            }
            if ($customerId !== '' && ! isset($customers[$customerId])) {
                $counts['customers_dropped']++;
            }
            $quoteId = LegacyValue::id($old->quote_id);
            $planId = LegacyValue::id($old->plan_id);
            $status = in_array($old->status, array_keys(WorkOrder::STATUSES), true) ? (string) $old->status : WorkOrder::OPEN;
            $data = WorkOrderData::clean(self::document($raw, $articles, $counts));
            $customerFields = [];
            foreach (WorkOrderBook::CUSTOMER_FIELDS as $field => $length) {
                $customerFields[$field] = LegacyValue::text($customer[$field] ?? '', $length);
            }
            $created = LegacyValue::moment($old->created_at) ?? now();
            $rows[] = [
                'id' => $id, 'tenant_id' => $tenantId, 'number' => LegacyValue::text($old->number, 40), 'status' => $status,
                'title' => LegacyValue::text($old->title !== '' ? $old->title : ($raw['title'] ?? ''), 200),
                'owner_id' => isset($users[$owner]) ? $owner : null, 'assignee_id' => isset($users[$assignee]) ? $assignee : null,
                'customer_id' => isset($customers[$customerId]) ? $customerId : null,
                'quote_id' => LegacyLinks::keep($quoteId, $quotes), 'quote_number' => LegacyValue::text($raw['quoteNumber'] ?? '', 40) ?: null,
                'plan_id' => LegacyLinks::keep($planId, $plans), 'plan_title' => LegacyValue::text($raw['planTitle'] ?? '', 200) ?: null,
                'customer' => json_encode($customerFields, JSON_THROW_ON_ERROR), 'customer_name' => $customerFields['name'],
                'address' => LegacyValue::text($old->address !== '' ? $old->address : $customerFields['address'], 400),
                'planned_date' => LegacyValue::day($old->planned_date) ?? LegacyValue::day($raw['plannedDate'] ?? null),
                'start_time' => WorkOrderData::time($raw['startTime'] ?? null), 'end_time' => WorkOrderData::time($raw['endTime'] ?? null),
                'days' => max(1, min(20, is_numeric($raw['days'] ?? null) ? (int) $raw['days'] : 1)),
                'crew' => LegacyValue::text($raw['crew'] ?? '', 200), 'instructions' => LegacyValue::text($raw['instructions'] ?? '', 4000),
                'site_notes' => LegacyValue::text($raw['siteNotes'] ?? '', 2000), 'internal_note' => LegacyValue::text($raw['internalNote'] ?? '', 2000),
                'data' => json_encode($data, JSON_THROW_ON_ERROR), 'revision' => 0,
                'deleted_at' => LegacyValue::moment($old->deleted_at), 'created_at' => $created, 'updated_at' => LegacyValue::moment($old->updated_at) ?? $created,
            ];
            $here[$id] = true;
            $counts['work_orders']++;
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('work_orders')->insert($chunk);
        }

        return $here;
    }

    /**
     * The document with the field names of this app. Material gets its article from the code.
     *
     * @param  array<array-key, mixed>  $raw
     * @param  array<string, string>  $articles
     * @param  array<string, int>  $counts
     * @return array<string, mixed>
     */
    private static function document(array $raw, array $articles, array &$counts): array
    {
        $design = is_array($raw['design'] ?? null) ? $raw['design'] : null;
        $report = is_array($raw['report'] ?? null) ? $raw['report'] : [];
        $steps = [];
        foreach (is_array($raw['steps'] ?? null) ? $raw['steps'] : [] as $step) {
            if (is_array($step)) {
                $steps[] = [...$step, 'actual_hours' => $step['actualHours'] ?? null];
            }
        }
        $materials = [];
        foreach (is_array($raw['materials'] ?? null) ? $raw['materials'] : [] as $material) {
            if (! is_array($material)) {
                continue;
            }
            $code = mb_strtoupper(LegacyValue::text($material['code'] ?? '', 40));
            if ($code !== '' && ! isset($articles[$code])) {
                $counts['articles_unknown']++;
            }
            $materials[] = [...$material, 'article_id' => $articles[$code] ?? null, 'quantity_hundredths' => (int) round((is_numeric($material['qty'] ?? null) ? (float) $material['qty'] : 0.0) * 100)];
        }

        return [
            'design' => $design === null ? null : [
                'lawn_m2' => $design['lawnM2'] ?? 0, 'sprinklers' => $design['sprinklers'] ?? 0, 'zones' => $design['zones'] ?? 0,
                'pressure_bar' => $design['pressureBar'] ?? 0, 'flow_m3h' => $design['flowM3h'] ?? 0, 'main_pipe' => $design['mainPipe'] ?? '', 'level' => $design['level'] ?? '',
            ],
            'zones' => array_map(static fn (mixed $zone): array => is_array($zone) ? [
                ...$zone, 'flow_lph' => $zone['flowLph'] ?? 0, 'pipe_m' => $zone['pipeM'] ?? 0, 'pressure_bar' => $zone['pressureBar'] ?? 0, 'required_bar' => $zone['requiredBar'] ?? 0,
            ] : [], is_array($raw['zones'] ?? null) ? $raw['zones'] : []),
            'heads' => array_map(static fn (mixed $head): array => is_array($head) ? [...$head, 'left_text' => $head['leftText'] ?? ''] : [], is_array($raw['heads'] ?? null) ? $raw['heads'] : []),
            'steps' => $steps,
            'materials' => $materials,
            'report' => ['notes' => $report['notes'] ?? '', 'completed_on' => $report['completedOn'] ?? null, 'signed_by' => $report['signedBy'] ?? ''],
        ];
    }

    /**
     * @param  array<string, true>  $users
     * @param  array<string, true>  $workOrders
     * @param  array<string, int>  $counts
     */
    private function importHours(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array $users, array $workOrders, array &$counts): void
    {
        if (! $legacy->has('work_order_hours')) {
            return;
        }
        $here = self::idSet(DB::table('work_order_hours')->where('tenant_id', $tenantId)->pluck('id')->all());
        $rows = [];
        foreach ($legacy->table('work_order_hours')->where('tenant_id', $legacyTenantId)->orderBy('created_at')
            ->get(['id', 'work_order_id', 'user_id', 'user_name', 'work_date', 'start_time', 'end_time', 'break_minutes', 'minutes', 'kind', 'step_id', 'note', 'client_id', 'created_by', 'created_at', 'updated_at']) as $old) {
            $id = LegacyValue::id($old->id);
            $workOrderId = LegacyValue::id($old->work_order_id);
            $minutes = is_numeric($old->minutes) ? (int) $old->minutes : 0;
            $date = LegacyValue::day($old->work_date);
            if (isset($here[$id]) || ! isset($workOrders[$workOrderId]) || $minutes < 1 || $minutes > WorkLog::MAX_MINUTES || $date === null) {
                $counts['hours_existing'] += isset($here[$id]) ? 1 : 0;

                continue;
            }
            $user = LegacyValue::id($old->user_id);
            if ($user !== '' && ! isset($users[$user])) {
                $counts['users_dropped']++;
            }
            $createdBy = LegacyValue::id($old->created_by);
            $created = LegacyValue::moment($old->created_at) ?? now();
            $rows[] = [
                'id' => $id, 'tenant_id' => $tenantId, 'work_order_id' => $workOrderId, 'user_id' => isset($users[$user]) ? $user : null,
                'user_name' => LegacyValue::text($old->user_name, 200), 'work_date' => $date,
                'start_time' => WorkOrderData::time($old->start_time), 'end_time' => WorkOrderData::time($old->end_time),
                'break_minutes' => max(0, min(WorkLog::MAX_MINUTES, is_numeric($old->break_minutes) ? (int) $old->break_minutes : 0)), 'minutes' => $minutes,
                'kind' => is_string($old->kind) && isset(WorkOrderHour::KINDS[$old->kind]) ? (string) $old->kind : 'werk', 'step_id' => LegacyValue::text($old->step_id, 64),
                'note' => LegacyValue::text($old->note, 500), 'client_id' => LegacyValue::text($old->client_id, 64) ?: null,
                'created_by' => isset($users[$createdBy]) ? $createdBy : null, 'created_at' => $created, 'updated_at' => LegacyValue::moment($old->updated_at) ?? $created,
            ];
            $counts['hours']++;
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('work_order_hours')->insert($chunk);
        }
    }

    /**
     * @param  array<string, true>  $users
     * @param  array<string, string>  $articles
     * @param  array<string, true>  $workOrders
     * @param  array<string, int>  $counts
     */
    private function importMaterials(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array $users, array $articles, array $workOrders, array &$counts): void
    {
        if (! $legacy->has('work_order_materials')) {
            return;
        }
        $here = self::idSet(DB::table('work_order_materials')->where('tenant_id', $tenantId)->pluck('id')->all());
        $rows = [];
        foreach ($legacy->table('work_order_materials')->where('tenant_id', $legacyTenantId)->orderBy('created_at')
            ->get(['id', 'work_order_id', 'user_id', 'user_name', 'used_on', 'code', 'description', 'unit', 'qty', 'note', 'client_id', 'stock_movement_id', 'created_by', 'created_at', 'updated_at']) as $old) {
            $id = LegacyValue::id($old->id);
            $workOrderId = LegacyValue::id($old->work_order_id);
            $hundredths = (int) round((is_numeric($old->qty) ? (float) $old->qty : 0.0) * 100);
            $date = LegacyValue::day($old->used_on);
            if (isset($here[$id]) || ! isset($workOrders[$workOrderId]) || $hundredths === 0 || $date === null) {
                $counts['materials_existing'] += isset($here[$id]) ? 1 : 0;

                continue;
            }
            $code = LegacyValue::text($old->code, 40);
            $articleId = $articles[mb_strtoupper($code)] ?? null;
            if ($code !== '' && $articleId === null) {
                $counts['articles_unknown']++;
            }
            $user = LegacyValue::id($old->user_id);
            if ($user !== '' && ! isset($users[$user])) {
                $counts['users_dropped']++;
            }
            $booked = $articleId !== null && LegacyValue::id($old->stock_movement_id) !== '';
            $createdBy = LegacyValue::id($old->created_by);
            $created = LegacyValue::moment($old->created_at) ?? now();
            $rows[] = [
                'id' => $id, 'tenant_id' => $tenantId, 'work_order_id' => $workOrderId, 'user_id' => isset($users[$user]) ? $user : null,
                'user_name' => LegacyValue::text($old->user_name, 200), 'used_on' => $date, 'article_id' => $articleId, 'code' => $code,
                'description' => LegacyValue::text($old->description, 500), 'unit' => LegacyValue::text($old->unit, 12),
                'quantity_hundredths' => max(-10_000_000, min(10_000_000, $hundredths)), 'note' => LegacyValue::text($old->note, 500),
                'client_id' => LegacyValue::text($old->client_id, 64) ?: null,
                'stock_article_id' => $booked ? $articleId : null, 'stock_booked' => $booked ? $hundredths * 100 : 0,
                'created_by' => isset($users[$createdBy]) ? $createdBy : null, 'created_at' => $created, 'updated_at' => LegacyValue::moment($old->updated_at) ?? $created,
            ];
            $counts['materials']++;
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('work_order_materials')->insert($chunk);
        }
    }

    /**
     * Copies the appointment link and the answers onto work orders that have none yet (also on a later run, so a link
     * read without the key gets its token once the key is there).
     *
     * @param  array<string, int>  $counts
     */
    private function importAppointments(LegacySchema $legacy, string $legacyTenantId, string $tenantId, ?string $masterKey, array &$counts): void
    {
        if (! $legacy->hasColumn('work_orders', 'share_hash')) {
            return;
        }
        $here = [];
        foreach (DB::table('work_orders')->where('tenant_id', $tenantId)->get(['id', 'share_hash', 'share_token', 'appointment']) as $row) {
            $here[LegacyValue::id($row->id)] = $row;
        }
        $old = $legacy->table('work_orders')->where('tenant_id', $legacyTenantId)
            ->where(static fn (Builder $query): Builder => $query->whereNotNull('share_hash')->orWhereNotNull('appointment'))
            ->get(['id', 'share_hash', 'share_token', 'shared_at', 'viewed_at', 'sent_at', 'sent_to', 'appointment']);
        foreach ($old as $row) {
            $id = LegacyValue::id($row->id);
            $current = $here[$id] ?? null;
            if ($current === null) {
                continue;
            }
            $update = [];
            $log = json_decode(is_string($row->appointment) ? $row->appointment : '[]', true);
            if (is_array($log) && $log !== [] && in_array($current->appointment, [null, '[]'], true)) {
                $update['appointment'] = json_encode(array_values(array_slice(array_filter($log, is_array(...)), -50)), JSON_THROW_ON_ERROR);
            }
            $hash = is_string($row->share_hash) ? strtolower($row->share_hash) : '';
            if (preg_match('/^[0-9a-f]{64}$/', $hash) === 1) {
                if ($current->share_hash === null) {
                    $update += [
                        'share_hash' => $hash, 'shared_at' => LegacyValue::moment($row->shared_at), 'viewed_at' => LegacyValue::moment($row->viewed_at),
                        'sent_at' => LegacyValue::moment($row->sent_at), 'sent_to' => LegacyValue::text($row->sent_to, 400) ?: null,
                    ];
                    $counts['appointment_links']++;
                }
                if ($current->share_token === null && ($current->share_hash === null || $current->share_hash === $hash)) {
                    $token = $masterKey !== null && is_string($row->share_token)
                        ? LegacyMailImport::open($row->share_token, $masterKey, $legacyTenantId.':afspraaklink:'.$id) : null;
                    if ($token !== null && hash_equals($hash, hash('sha256', $token))) {
                        $update['share_token'] = Crypt::encryptString($token);
                    } elseif (is_string($row->share_token) && $row->share_token !== '') {
                        $counts['appointment_tokens_unreadable']++;
                    }
                }
            }
            if ($update !== []) {
                DB::table('work_orders')->where('tenant_id', $tenantId)->where('id', $id)->update($update);
            }
        }
    }

    /**
     * Copies the photos of the work orders, opened with the old key and sealed again with the key of this app.
     *
     * @param  array<string, true>  $users
     * @param  array<string, true>  $workOrders
     * @param  array<string, int>  $counts
     */
    private function importPhotos(LegacySchema $legacy, string $legacyTenantId, string $tenantId, array $users, array $workOrders, ?string $masterKey, array &$counts): void
    {
        if (! $legacy->has('work_order_photos')) {
            return;
        }
        $here = self::idSet(DB::table('work_order_photos')->where('tenant_id', $tenantId)->pluck('id')->all());
        $ids = $legacy->table('work_order_photos')->where('tenant_id', $legacyTenantId)->orderBy('created_at')->pluck('id')->all();
        foreach (array_chunk($ids, 20) as $chunk) {
            $rows = [];
            foreach ($legacy->table('work_order_photos')->where('tenant_id', $legacyTenantId)->whereIn('id', $chunk)
                ->get(['id', 'work_order_id', 'uploaded_by', 'kind', 'caption', 'customer_visible', 'mime', 'width', 'height', 'size', 'taken_at', 'image', 'thumb', 'created_at']) as $old) {
                $id = LegacyValue::id($old->id);
                $workOrderId = LegacyValue::id($old->work_order_id);
                if (isset($here[$id])) {
                    $counts['photos_existing']++;

                    continue;
                }
                if (! isset($workOrders[$workOrderId]) || ! is_string($old->mime) || ! in_array($old->mime, WorkOrderPhotos::MIMES, true)) {
                    continue;
                }
                if ($masterKey === null) {
                    $counts['photos_waiting']++;

                    continue;
                }
                $context = $legacyTenantId.':foto:'.$id.':';
                $image = is_string($old->image) ? self::openFile($old->image, $masterKey, $context.'beeld') : null;
                $thumb = is_string($old->thumb) ? self::openFile($old->thumb, $masterKey, $context.'mini') : null;
                if ($image === null || $thumb === null) {
                    $counts['photos_unreadable']++;

                    continue;
                }
                $uploadedBy = LegacyValue::id($old->uploaded_by);
                $created = LegacyValue::moment($old->created_at) ?? now();
                $rows[] = [
                    'id' => $id, 'tenant_id' => $tenantId, 'work_order_id' => $workOrderId, 'uploaded_by' => isset($users[$uploadedBy]) ? $uploadedBy : null,
                    'kind' => is_string($old->kind) && isset(WorkOrderPhotos::KINDS[$old->kind]) ? $old->kind : 'oplevering',
                    'caption' => LegacyValue::text($old->caption, 300), 'customer_visible' => is_numeric($old->customer_visible) && (int) $old->customer_visible === 1, 'mime' => $old->mime,
                    'width' => is_numeric($old->width) ? (int) $old->width : null, 'height' => is_numeric($old->height) ? (int) $old->height : null,
                    'size_bytes' => strlen($image), 'taken_at' => LegacyValue::moment($old->taken_at),
                    'image' => Crypt::encryptString($image), 'thumb' => Crypt::encryptString($thumb), 'created_at' => $created, 'updated_at' => $created,
                ];
                $here[$id] = true;
                $counts['photos']++;
            }
            if ($rows !== []) {
                DB::table('work_order_photos')->insert($rows);
            }
        }
    }

    /**
     * Opens a file of the old vault (`f1:iv:tag:ciphertext`, base64url, own HKDF key); null when it does not open.
     */
    public static function openFile(string $sealed, string $masterKey, string $context): ?string
    {
        $parts = explode(':', $sealed);
        if (count($parts) !== 4 || $parts[0] !== 'f1') {
            return null;
        }
        $decoded = array_map(static fn (string $part): string|false => base64_decode(strtr($part, '-_', '+/'), true), array_slice($parts, 1));
        [$iv, $tag, $ciphertext] = $decoded;
        if ($iv === false || $tag === false || $ciphertext === false || strlen($tag) !== 16) {
            return null;
        }
        $plain = openssl_decrypt($ciphertext, 'aes-256-gcm', hash_hkdf('sha256', $masterKey, 32, 'aquatech:bestanden'), OPENSSL_RAW_DATA, $iv, $tag, $context);
        if ($plain === false) {
            return null;
        }

        return $plain;
    }

    /**
     * Seals a file like the old vault; only for tests that build an old database.
     */
    public static function sealFile(string $bytes, string $masterKey, string $context): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = (string) openssl_encrypt($bytes, 'aes-256-gcm', hash_hkdf('sha256', $masterKey, 32, 'aquatech:bestanden'), OPENSSL_RAW_DATA, $iv, $tag, $context);

        return implode(':', ['f1', ...array_map(static fn (string $part): string => rtrim(strtr(base64_encode($part), '+/', '-_'), '='), [$iv, $tag, $ciphertext])]);
    }

    /**
     * @param  array<array-key, mixed>  $ids
     * @return array<string, true>
     */
    private static function idSet(array $ids): array
    {
        $set = [];
        foreach ($ids as $id) {
            $set[LegacyValue::id($id)] = true;
        }

        return $set;
    }
}
