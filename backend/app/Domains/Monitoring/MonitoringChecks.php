<?php

namespace App\Domains\Monitoring;

use App\Domains\Auth\Microsoft\MicrosoftLogin;
use App\Domains\Backups\BackupHost;
use App\Domains\Backups\BackupStatus;
use App\Domains\Backups\RemoteCopy;
use App\Domains\Backups\RestoreTest;
use App\Domains\Backups\ServerBackups;
use App\Domains\Inquiries\Mail\InquiryConversation;
use App\Domains\Inquiries\Mail\InquiryMailbox;
use App\Domains\Invoices\Visma\VismaSettings;
use App\Domains\Mail\GraphTokenProvider;
use App\Domains\Mail\MailAccount;
use App\Domains\Orderpick\Dpd\DpdSettings;
use App\Domains\Settings\Settings;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockConsistency;
use App\Domains\SystemUpdate\SystemUpdate;
use App\Domains\WorkOrders\DoubleBookedStock;
use App\Support\LocalDay;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The checks of the monitoring (ADR 0116), after hub/backend/src/platform/monitoring-checks.js and limited to what
 * exists in the nieuwe stack: database, disk space, server back-up, Drive copy and its check, queue, failed jobs,
 * mail, Mollie, Visma and DPD; disk space also from the host's own measurement and the backup schedule (TAK-0186). A check returns `ok`, `skip` (nothing to check) or a problem with `severity` and
 * `message`. Costly external checks (mail token, Mollie key) run at most once an hour per configuration.
 *
 * @phpstan-import-type MonitoringConfig from MonitoringSettings
 * @phpstan-import-type RestoreRun from RestoreTest
 *
 * @phpstan-type Result array{ok: bool, skip?: bool, severity?: string, message?: string, info?: string}
 * @phpstan-type Check array{key: string, title: string, interval: int, run: Closure(MonitoringConfig): Result}
 */
final class MonitoringChecks
{
    private const int EXTERNAL_CACHE_MINUTES = 60;

    /** The restart counts of the previous round of the `containers` check. */
    private const string CONTAINERS_CACHE_KEY = 'bewaking:containers';

    private const int VISMA_WINDOW_HOURS = 24;

    private const int VISMA_REPEATED = 3;

    /** The check of the Drive copy runs weekly; older than this it is overdue. */
    private const int DRIVE_CHECK_MAX_DAYS = 9;

    /** Below this many MB free on the host disk the server refuses updates (require_disk in ops/servertaken/lib.sh, 8 GB; Melding: TAK-0311). */
    private const int UPDATE_LIMIT_MB = 8192;

    /** Warn this far above the update limit, so there is time to free space (Melding: TAK-0186). */
    private const int UPDATE_WARNING_MB = 12288;

    /**
     * servertaak 0009 runs every quarter of an hour, and a backup may take two hours before it reports again; a status
     * older than both means it stopped (Melding: TAK-0527).
     */
    private const int BACKUP_TASK_MAX_MINUTES = 150;

    /** The full backup is weekly, plus a day. */
    private const int FULL_BACKUP_MAX_DAYS = 8;

    /** The base backup next to the WAL archive is the weekly full backup. */
    private const int WAL_BASE_MAX_DAYS = 9;

    /** The table sizes the growth is measured from, and after how many days they are replaced. */
    private const string SIZES_CACHE_KEY = 'monitoring:table-sizes';

    private const int SIZES_DAYS = 30;

    /** Growth of a smaller table says nothing. */
    private const int LARGE_TABLE_BYTES = 50 * 1024 * 1024;

    /** From this many days before the end of the Microsoft 365 secret Bewaking warns. */
    private const int SECRET_WARNING_DAYS = 30;

    /** servertaak 0021 runs every five minutes; its status older than this means it stopped. */
    private const int WAL_TASK_MAX_MINUTES = 30;

    /** WAL waiting in the spool longer than this: the task cannot encrypt them (key, disk). */
    private const int WAL_SPOOL_MAX_MINUTES = 30;

    /** The Drive round runs hourly; a WAL file or base backup not on Drive after this many minutes is a warning. */
    private const int WAL_NOT_ON_DRIVE_MINUTES = 180;

    /** On the shared database server: the status is written every 10 minutes and handed on every 15. */
    private const int SHARED_WAL_STATUS_MAX_MINUTES = 60;

    /** The base backup is made every night. */
    private const int SHARED_BASE_MAX_HOURS = 36;

    /** The point-in-time trial runs every week. */
    private const int SHARED_TRIAL_MAX_DAYS = 9;

    /** A backup only starts when this percentage of the disk stays free afterwards (MIN_FREE_AFTER_PCT in back-up-lib.sh). */
    private const int BACKUP_RESERVE_PCT = 10;

    public function __construct(
        private readonly MonitoringSettings $settings,
        private readonly BackupStatus $backups,
        private readonly ServerBackups $serverBackups,
        private readonly BackupHost $backupHost,
        private readonly MailAccount $mail,
        private readonly GraphTokenProvider $graph,
        private readonly Tenancy $tenancy,
        private readonly SystemUpdate $systemUpdate,
        private readonly RestoreTest $restoreTests,
        private readonly RemoteCopy $remoteCopy,
    ) {}

    /**
     * Every check, in the order of the screen.
     *
     * @return list<Check>
     */
    public function all(): array
    {
        return [
            ['key' => 'database', 'title' => 'Database bereikbaar', 'interval' => 5, 'run' => $this->database(...)],
            ['key' => 'database-grootte', 'title' => 'Grootte van de database', 'interval' => 720, 'run' => $this->databaseSize(...)],
            ['key' => 'schijf', 'title' => 'Vrije schijfruimte', 'interval' => 15, 'run' => $this->disk(...)],
            ['key' => 'backup', 'title' => 'Back-up op de server', 'interval' => 60, 'run' => $this->backup(...)],
            ['key' => 'drive', 'title' => 'Kopie naar Google Drive', 'interval' => 60, 'run' => $this->drive(...)],
            ['key' => 'fysieke-back-up', 'title' => 'Back-upschema (volledig en incrementeel)', 'interval' => 15, 'run' => $this->physicalBackup(...)],
            ['key' => 'wal-archief', 'title' => 'WAL-archief en herstel tot op de minuut', 'interval' => 15, 'run' => $this->walArchive(...)],
            ['key' => 'kopie-thuis', 'title' => 'Kopie van de back-ups op de Proxmox', 'interval' => 60, 'run' => $this->remoteCopy(...)],
            ['key' => 'sleutels-thuis', 'title' => 'Sleutels voor herstel op de Proxmox', 'interval' => 60, 'run' => $this->homeKeys(...)],
            ['key' => 'hersteltest', 'title' => 'Hersteltest van de back-up', 'interval' => 60, 'run' => $this->restoreTest(...)],
            ['key' => 'drive-controle', 'title' => 'Controle van de Drive-kopie', 'interval' => 60, 'run' => $this->driveCheck(...)],
            ['key' => 'wachtrij', 'title' => 'Wachtrij (achtergrondtaken)', 'interval' => 5, 'run' => $this->queue(...)],
            ['key' => 'serverfouten', 'title' => 'Mislukte achtergrondtaken', 'interval' => 5, 'run' => $this->failedJobs(...)],
            ['key' => 'mail', 'title' => 'Mail (Microsoft Graph)', 'interval' => 15, 'run' => $this->mailCheck(...)],
            ['key' => 'microsoft-inloggen', 'title' => 'Inloggen met Microsoft', 'interval' => 720, 'run' => $this->microsoftLogin(...)],
            ['key' => 'aanvraag-postvakken', 'title' => 'Postvakken van de aanvragen', 'interval' => 15, 'run' => $this->inquiryMail(...)],
            ['key' => 'mollie', 'title' => 'Online betalen (Mollie)', 'interval' => 15, 'run' => $this->mollie(...)],
            ['key' => 'visma', 'title' => 'Visma eAccounting', 'interval' => 15, 'run' => $this->visma(...)],
            ['key' => 'dpd', 'title' => 'DPD verzendlabels', 'interval' => 60, 'run' => $this->dpd(...)],
            ['key' => 'webshop-verpakkingen', 'title' => 'Verpakkingen in de webshop', 'interval' => 60, 'run' => $this->shopPackagings(...)],
            ['key' => 'werkorder-dubbel-afgeboekt', 'title' => 'Dubbel afgeboekt materiaal van werkorders', 'interval' => 60, 'run' => $this->doubleBookedWorkOrders(...)],
            ['key' => 'voorraad-klopt', 'title' => 'Voorraad klopt met mutaties, partijen en reserveringen', 'interval' => 1440, 'run' => $this->stockAddsUp(...)],
            ['key' => 'containers', 'title' => 'Herstarts van de server-onderdelen', 'interval' => 15, 'run' => $this->containers(...)],
            ['key' => 'serverbestanden', 'title' => 'Serverbestanden horen bij deze versie', 'interval' => 60, 'run' => $this->serverFiles(...)],
            ['key' => 'koppelingen-opgeruimd', 'title' => 'Opgeruimde koppelingen (databasesleutels)', 'interval' => 60, 'run' => $this->cleanedLinks(...)],
        ];
    }

    /**
     * What the checks of the backups on this server say now, for the health API (Melding: TAK-0579). They only read files and settings of this
     * server, so they can run on every call instead of waiting for the next round.
     *
     * @return array{dump: Result, schedule: Result, archive: Result}
     */
    public function serverBackups(): array
    {
        return [
            'dump' => $this->backup($this->settings->config()),
            'schedule' => $this->physicalBackup(),
            'archive' => $this->walArchive(),
        ];
    }

    /**
     * The same for the copies outside this server; `skip` for one that is not in use.
     *
     * @return array{home: Result, drive: Result}
     */
    public function backupCopies(): array
    {
        return ['home' => $this->remoteCopy(), 'drive' => $this->drive()];
    }

    /**
     * @param  MonitoringConfig  $config
     * @return Result
     */
    private function database(array $config): array
    {
        $started = hrtime(true);
        try {
            DB::select('SELECT 1 AS ok');
        } catch (Throwable $error) {
            return self::problem('fout', 'De database antwoordt niet: '.$error->getMessage());
        }
        $elapsed = (int) round((hrtime(true) - $started) / 1_000_000);
        $limit = $config['thresholds']['db_slow_ms'];
        if ($elapsed > $limit) {
            return self::problem('waarschuwing', "De database reageert traag: {$elapsed} ms (drempel {$limit} ms).");
        }

        return self::ok();
    }

    /**
     * The size of the database and its five largest tables (Melding: TAK-0539). A large table that grew by more than half
     * in a month is a warning: a clean-up was forgotten or stopped. The figures to compare with are at most a month old.
     *
     * @return Result
     */
    private function databaseSize(): array
    {
        $sizes = [];
        $found = DB::select("SELECT c.relname AS name, pg_total_relation_size(c.oid) AS bytes FROM pg_class c WHERE c.relkind = 'r' AND c.relnamespace = current_schema()::regnamespace ORDER BY bytes DESC, name");
        foreach ($found as $table) {
            if (is_object($table) && isset($table->name, $table->bytes) && is_string($table->name) && is_numeric($table->bytes)) {
                $sizes[$table->name] = (int) $table->bytes;
            }
        }
        $now = CarbonImmutable::now();
        $earlier = Cache::get(self::SIZES_CACHE_KEY);
        $then = is_array($earlier) && is_array($earlier['tables'] ?? null) ? $earlier['tables'] : [];
        $at = is_array($earlier) && is_string($earlier['at'] ?? null) ? $earlier['at'] : '';
        if ($then === [] || $at === '' || CarbonImmutable::parse($at)->lessThan($now->subDays(self::SIZES_DAYS))) {
            Cache::forever(self::SIZES_CACHE_KEY, ['at' => $now->toIso8601String(), 'tables' => $sizes]);
        }
        $grown = [];
        foreach ($sizes as $name => $bytes) {
            $before = $then[$name] ?? null;
            if (is_int($before) && $bytes >= self::LARGE_TABLE_BYTES && $bytes * 2 > $before * 3) {
                $grown[] = $name.' van '.self::megabytes($before).' naar '.self::megabytes($bytes);
            }
        }
        $largest = [];
        foreach (array_slice($sizes, 0, 5, true) as $name => $bytes) {
            $largest[] = $name.' '.self::megabytes($bytes);
        }
        $info = 'De database is '.self::megabytes(array_sum($sizes)).'. Grootste tabellen: '.implode(', ', $largest).'.';

        return $grown === []
            ? ['ok' => true, 'info' => $info]
            : self::problem('waarschuwing', 'Snel gegroeid sinds '.CarbonImmutable::parse($at)->timezone('Europe/Amsterdam')->format('d-m-Y').': '.implode(', ', $grown).'. Kijk of het opruimen van oude regels nog werkt. '.$info);
    }

    private static function megabytes(int $bytes): string
    {
        return $bytes >= 1024 ** 3 ? number_format($bytes / 1024 ** 3, 1, ',', '.').' GB' : number_format($bytes / 1024 ** 2, 0, ',', '.').' MB';
    }

    /**
     * Free space on the storage directory and the back-up directory. Below a threshold is a warning, below half of it
     * an error.
     *
     * @param  MonitoringConfig  $config
     * @return Result
     */
    private function disk(array $config): array
    {
        $directories = ['opslag' => storage_path()];
        $backupDirectory = $this->serverBackups->directory();
        if ($backupDirectory !== '') {
            $directories['back-upmap'] = $backupDirectory;
        }
        $minPct = $config['thresholds']['disk_min_free_pct'];
        $minMb = $config['thresholds']['disk_min_free_mb'];
        $worst = null;
        $measured = 0;
        foreach ($directories as $label => $directory) {
            $free = @disk_free_space($directory);
            $total = @disk_total_space($directory);
            if ($free === false || $total === false || $total <= 0) {
                continue;
            }
            $measured++;
            $freeMb = (int) floor($free / 1048576);
            $freePct = $free / $total * 100;
            $severity = match (true) {
                $freePct < $minPct / 2 || $freeMb < $minMb / 2 => 'fout',
                $freePct < $minPct || $freeMb < $minMb => 'waarschuwing',
                default => null,
            };
            if ($severity !== null && ($worst === null || ($severity === 'fout' && $worst[0] !== 'fout'))) {
                $percent = number_format($freePct, 1, ',', '');
                $worst = [$severity, "Weinig schijfruimte bij de {$label}: {$freeMb} MB vrij ({$percent}%). Drempel: {$minMb} MB of {$minPct}%."];
            }
        }
        $host = $this->hostDisk();
        if ($host !== null) {
            $measured++;
            if ($worst === null || ($host[0] === 'fout' && $worst[0] !== 'fout')) {
                $worst = $host;
            }
        }
        if ($measured === 0) {
            return self::skip();
        }

        return $worst === null ? self::ok() : self::problem($worst[0], $worst[1]);
    }

    /**
     * The host disk as servertaak 0009 measured it (back-ups.json `space`): below the update limit is an error, below
     * the early-warning line or too small for the next full backup a warning. Null when the host does not report it
     * (or no longer: an old measurement says nothing, `fysieke-back-up` reports that) or all is well. Always names the expected size of the next backup, so the admin knows how much room to make.
     *
     * @return array{0: string, 1: string}|null
     */
    private function hostDisk(): ?array
    {
        $backups = $this->backupHost->backups();
        $space = $backups['space'];
        if ($space === null || self::olderThanMinutes($backups['checked_at'], self::BACKUP_TASK_MAX_MINUTES)) {
            return null;
        }
        $freePct = $space['free_mb'] / $space['total_mb'] * 100;
        $reserveMb = intdiv($space['total_mb'] * self::BACKUP_RESERVE_PCT, 100);
        $fitsFull = $reserveMb <= $space['free_mb'] - $space['next_full_mb'];
        $percent = number_format($freePct, 1, ',', '');
        $next = "Volgende volledige back-up: ongeveer {$space['next_full_mb']} MB, incrementeel ongeveer {$space['next_incremental_mb']} MB.";
        $advice = 'Maak ruimte met servertaak 0010 (schijfruimte vrijmaken).';
        $limitGb = intdiv(self::UPDATE_LIMIT_MB, 1024);
        if ($space['free_mb'] < self::UPDATE_LIMIT_MB) {
            return ['fout', "De server heeft {$space['free_mb']} MB vrij ({$percent}%): onder {$limitGb} GB worden updates geweigerd. {$next} {$advice}"];
        }
        if ($space['free_mb'] < self::UPDATE_WARNING_MB) {
            return ['waarschuwing', "De server heeft {$space['free_mb']} MB vrij ({$percent}%): onder {$limitGb} GB worden updates geweigerd. {$next} {$advice}"];
        }
        if (! $fitsFull) {
            return ['waarschuwing', 'De volgende volledige back-up past niet met '.self::BACKUP_RESERVE_PCT."% marge: {$space['free_mb']} MB vrij. {$next} {$advice}"];
        }

        return null;
    }

    /**
     * The last run of the backup schedule (servertaak 0009): failed is an error, skipped for lack of disk space a
     * warning. The task itself having stopped is an error too, and a full backup that is overdue a warning: the last good
     * run would otherwise keep this green for good. A server without the schedule has nothing to check.
     *
     * @return Result
     */
    private function physicalBackup(): array
    {
        $backups = $this->backupHost->backups();
        $last = $backups['last'];
        if ($last === null) {
            return self::skip();
        }
        if (self::olderThanMinutes($backups['checked_at'], self::BACKUP_TASK_MAX_MINUTES)) {
            return self::problem('fout', 'Servertaak 0009 (back-ups beheren) heeft al meer dan '.self::BACKUP_TASK_MAX_MINUTES.' minuten niet gedraaid: er worden geen back-ups meer gemaakt en Terugzetten werkt niet. Zie servertaak 0009 --diagnose.');
        }
        $full = '';
        foreach ($backups['chains'] as $chain) {
            foreach ($chain['backups'] as $backup) {
                $full = $backup['kind'] === 'volledig' ? max($full, $backup['made_at']) : $full;
            }
        }
        $overdue = $full !== '' && CarbonImmutable::parse($full)->lessThan(CarbonImmutable::now()->subDays(self::FULL_BACKUP_MAX_DAYS));

        return match ($last['state']) {
            'mislukt' => self::problem('fout', 'De laatste back-up is mislukt: '.$last['message']),
            'overgeslagen' => self::problem('waarschuwing', $last['message'] !== '' ? $last['message'] : 'De laatste back-up is overgeslagen.'),
            default => $overdue ? self::problem('waarschuwing', 'De nieuwste volledige back-up is ouder dan '.self::FULL_BACKUP_MAX_DAYS.' dagen, terwijl er elke week een hoort te komen.') : self::ok(),
        };
    }

    /**
     * The WAL archive of a stack with its own database (servertaak 0021, ADR 0165): archiving off or failing and a
     * stalled task are errors; WAL that stays in the spool, or files that are not on Google Drive after
     * WAL_NOT_ON_DRIVE_MINUTES, are warnings. A host without this archive can have the one of the shared server.
     *
     * @return Result
     */
    private function walArchive(): array
    {
        $wal = $this->backupHost->walArchive();
        if ($wal === null) {
            return $this->sharedServerArchive();
        }
        if ($wal['error'] !== '') {
            return self::problem('fout', 'WAL-archief: '.$wal['error']);
        }
        if ($wal['archive_mode'] !== 'on') {
            return self::problem('fout', 'De WAL-archivering van de database staat uit: draai servertaak 0021 --installeren.');
        }
        if ($wal['checked_at'] === '' || CarbonImmutable::parse($wal['checked_at'])->diffInMinutes(CarbonImmutable::now(), true) > self::WAL_TASK_MAX_MINUTES) {
            return self::problem('fout', 'Servertaak 0021 (WAL-bestanden klaarzetten) heeft al meer dan '.self::WAL_TASK_MAX_MINUTES.' minuten niet gedraaid.');
        }
        if ($wal['last_failed_at'] !== '' && strcmp($wal['last_failed_at'], $wal['last_archived_at']) > 0) {
            return self::problem('fout', 'PostgreSQL kan WAL-bestanden niet archiveren (archive_command faalt sinds '.$wal['last_failed_at'].'). Zie servertaak 0021 --diagnose.');
        }
        if ($wal['spool_oldest_minutes'] > self::WAL_SPOOL_MAX_MINUTES) {
            return self::problem('waarschuwing', "{$wal['spool_files']} WAL-bestanden wachten al {$wal['spool_oldest_minutes']} minuten op versleutelen (servertaak 0021).");
        }
        if ($wal['not_on_drive_oldest_minutes'] > self::WAL_NOT_ON_DRIVE_MINUTES) {
            return self::problem('waarschuwing', "{$wal['not_on_drive']} WAL- of basisback-upbestanden staan na {$wal['not_on_drive_oldest_minutes']} minuten nog niet op Google Drive. Controleer de Drive-kopie; de server houdt ze tot ze er staan.");
        }
        $base = preg_match('/^base-(\d{8})-/', $wal['newest_base'], $match) === 1 ? CarbonImmutable::createFromFormat('!Ymd', $match[1]) : null;
        if ($base !== null && $base->lessThan(CarbonImmutable::now()->subDays(self::WAL_BASE_MAX_DAYS))) {
            return self::problem('waarschuwing', 'De nieuwste basisback-up bij het WAL-archief is ouder dan '.self::WAL_BASE_MAX_DAYS.' dagen: herstel tot op de minuut duurt dan steeds langer. Controleer het back-upschema (servertaak 0009).');
        }

        return self::ok();
    }

    /**
     * The WAL archive, base backup and weekly trial restore of the shared database server (apps01, `deploy/apps01/wal`).
     * A host without them has nothing to check.
     *
     * @return Result
     */
    private function sharedServerArchive(): array
    {
        $archive = $this->backupHost->sharedServerArchive();
        if ($archive === null) {
            return self::skip();
        }
        $now = CarbonImmutable::now();
        $olderThan = static fn (string $moment, CarbonImmutable $limit): bool => $moment === '' || CarbonImmutable::parse($moment)->lessThan($limit);
        if ($olderThan($archive['checked_at'], $now->subMinutes(self::SHARED_WAL_STATUS_MAX_MINUTES))) {
            return self::problem('fout', 'De status van het WAL-archief is al meer dan '.self::SHARED_WAL_STATUS_MAX_MINUTES.' minuten niet bijgewerkt (aquatech-wal-status.timer of servertaak 0009).');
        }
        if ($archive['archiving'] === 'uit') {
            return self::problem('fout', 'De WAL-archivering van de database staat uit: terugzetten tot op de minuut kan niet.');
        }
        if ($archive['archiving'] === 'fout') {
            return self::problem('fout', 'PostgreSQL kan WAL-bestanden niet archiveren (laatste fout '.$archive['last_failed_at'].'). Controleer de vrije schijfruimte van de server.');
        }
        if ($olderThan($archive['last_base_at'], $now->subHours(self::SHARED_BASE_MAX_HOURS))) {
            return self::problem('fout', 'De nachtelijke basisback-up is mislukt of ontbreekt: de laatste is van '.($archive['last_base_at'] === '' ? 'nooit' : $archive['last_base_at']).'.');
        }
        if ($archive['trial'] !== null && $archive['trial']['state'] !== 'geslaagd') {
            return self::problem('fout', 'De wekelijkse herstelproef tot op de minuut is mislukt: '.$archive['trial']['message']);
        }
        if ($archive['trial'] !== null && $olderThan($archive['trial']['finished_at'], $now->subDays(self::SHARED_TRIAL_MAX_DAYS))) {
            return self::problem('waarschuwing', 'De wekelijkse herstelproef tot op de minuut heeft al meer dan '.self::SHARED_TRIAL_MAX_DAYS.' dagen niet gedraaid.');
        }

        return self::ok();
    }

    /**
     * @param  MonitoringConfig  $config
     * @return Result
     */
    private function backup(array $config): array
    {
        $server = $this->backups->summary()['server'];
        if (! $server['configured']) {
            return self::skip();
        }
        if (! $server['readable']) {
            return self::problem('fout', 'De back-upmap kan niet worden gelezen (servertaak 0005).');
        }
        if ($server['latest_at'] === '') {
            return self::problem('fout', 'Er is nog geen back-up op de server gevonden.');
        }
        $limit = $config['thresholds']['backup_max_hours'];
        if ($server['age_hours'] !== null && $server['age_hours'] > $limit) {
            return self::problem('fout', "De nieuwste back-up is {$server['age_hours']} uur oud (drempel {$limit} uur). Controleer de nachtelijke back-up op de server.");
        }

        return self::ok();
    }

    /**
     * @return Result
     */
    private function drive(): array
    {
        $drive = $this->backups->summary()['drive'];
        if ($drive['needs_reconnect'] && ($drive['enabled'] || $drive['connected'])) {
            return self::problem('fout', 'Google Drive weigert de koppeling: verbind opnieuw in Beheer > Koppelingen > Google Drive.');
        }
        if (! $drive['enabled'] || ! $drive['connected']) {
            return self::skip();
        }
        if ($drive['failing']) {
            return self::problem('waarschuwing', 'De laatste upload naar Google Drive is mislukt; hij wordt automatisch opnieuw geprobeerd.');
        }

        return self::ok();
    }

    /**
     * The copies kept at home (servertaak 0026, ADR 0184). A server without them has nothing to check.
     *
     * @return Result
     */
    private function remoteCopy(): array
    {
        $copy = $this->remoteCopy->last();
        if ($copy === null) {
            return self::skip();
        }
        if (! $this->remoteCopy->overdue()) {
            return self::ok();
        }
        $reason = $this->remoteCopy->silent() ? 'De VM meldt zich niet meer: controleer of hij aan staat.' : 'Laatste melding: '.$copy['message'];

        return self::problem('waarschuwing', 'Er is al meer dan '.RemoteCopy::MAX_AGE_HOURS.' uur geen goede kopie van de back-ups op de Proxmox gemaakt (servertaak 0026). '.$reason);
    }

    /**
     * The recovery keys at home against those of this server (Melding: TAK-0581): with another key a copy, or the
     * encrypted settings in it, stays closed after a disaster. Not part of the copy check, which is about the files.
     *
     * @return Result
     */
    private function homeKeys(): array
    {
        $keys = $this->remoteCopy->keys($this->backupHost);
        if ($keys['master'] === RemoteCopy::KEY_DIFFERENT) {
            return self::problem('waarschuwing', 'De hoofdsleutel op de Proxmox is een andere dan die van deze server: de kopieën van de back-ups zijn er niet mee te openen. Vergelijk beide met de wachtwoordkluis.');
        }
        if ($keys['app'] === RemoteCopy::KEY_DIFFERENT) {
            return self::problem('waarschuwing', 'De app-sleutel op de Proxmox is een andere dan die van deze server: na een herstel zijn opgeslagen instellingen er niet mee te openen. Zet de app_key van deze server in de wachtwoordkluis en op de VM (servertaak 0022 --app-sleutel-zetten).');
        }

        return in_array(RemoteCopy::KEY_SAME, $keys, true) ? self::ok() : self::skip();
    }

    /**
     * The weekly restore tests (servertaak 0007, or 0022 on the Proxmox: the dump and the base backup with WAL): every
     * current run counts and the worst is reported. A server where the task never ran has nothing to check yet.
     *
     * @return Result
     */
    private function restoreTest(): array
    {
        $results = array_map($this->restoreRun(...), $this->restoreTests->current());
        if ($results === []) {
            return self::skip();
        }
        $problems = array_filter($results, static fn (array $result): bool => ! $result['ok']);
        usort($problems, static fn (array $left, array $right): int => ($right['severity'] ?? '') === 'fout' ? (($left['severity'] ?? '') === 'fout' ? 0 : 1) : 0);

        return $problems[0] ?? self::ok();
    }

    /**
     * @param  RestoreRun  $run
     * @return Result
     */
    private function restoreRun(array $run): array
    {
        $what = ['dump' => 'De hersteltest van de nachtelijke back-up', 'keten' => 'De hersteltest van de volledige back-up met de wijzigingen daarna'][$run['kind']] ?? 'De hersteltest van de back-up';
        if ($run['state'] === 'mislukt') {
            return self::problem('fout', "{$what} is mislukt: ".$run['message']);
        }
        if ($run['state'] === 'overgeslagen') {
            return self::problem('waarschuwing', "{$what} is overgeslagen: ".$run['message']);
        }
        if ($run['state'] === 'waarschuwing') {
            return self::problem('waarschuwing', "{$what} gaf een waarschuwing: ".$run['message']);
        }
        if ($run['state'] === 'bezig' && $run['started_at'] !== '' && CarbonImmutable::parse($run['started_at'])->diffInHours(CarbonImmutable::now(), true) > RestoreTest::MAX_RUNNING_HOURS) {
            return self::problem('waarschuwing', "{$what} staat al meer dan ".RestoreTest::MAX_RUNNING_HOURS.' uur op "bezig": de server is vermoedelijk gestopt tijdens de test (servertaak 0007).');
        }
        $last = $run['finished_at'] !== '' ? $run['finished_at'] : $run['started_at'];
        if ($last !== '' && CarbonImmutable::parse($last)->diffInDays(CarbonImmutable::now(), true) > RestoreTest::MAX_AGE_DAYS) {
            return self::problem('waarschuwing', "{$what} heeft al meer dan ".RestoreTest::MAX_AGE_DAYS.' dagen niet gedraaid (servertaak 0007, of 0022 op de Proxmox).');
        }

        return self::ok();
    }

    /**
     * @return Result
     */
    private function driveCheck(): array
    {
        $summary = $this->backups->summary();
        if (! $summary['drive']['connected'] || ! $summary['check']['enabled']) {
            return self::skip();
        }
        $state = $summary['check']['state'];
        if ($state === 'mislukt') {
            return self::problem('fout', 'De laatste controle van de Drive-kopie is mislukt. Zie Beheer > Systeem > Back-ups.');
        }
        if ($state === 'waarschuwing') {
            return self::problem('waarschuwing', 'De laatste controle van de Drive-kopie gaf een waarschuwing. Zie Beheer > Systeem > Back-ups.');
        }
        $at = $summary['check']['at'];
        if ($at !== '' && CarbonImmutable::parse($at)->diffInDays(CarbonImmutable::now(), true) > self::DRIVE_CHECK_MAX_DAYS) {
            return self::problem('waarschuwing', 'De Drive-kopie is al meer dan '.self::DRIVE_CHECK_MAX_DAYS.' dagen niet gecontroleerd.');
        }

        return self::ok();
    }

    /**
     * The queue workers run when no job waits longer than the threshold (framework table `jobs`, no tenant column). A job
     * on the queue for long work may wait longer while the worker of that queue is busy: a Drive copy or check takes up
     * to an hour and the scheduled Mollie and GO! rounds line up behind it (Melding: TAK-0337).
     *
     * @param  MonitoringConfig  $config
     * @return Result
     */
    private function queue(array $config): array
    {
        $limit = $config['thresholds']['queue_max_minutes'];
        $longQueue = config()->string('queue.connections.database_long.queue');
        $longBusy = DB::table('jobs')->where('queue', $longQueue)
            ->where('reserved_at', '>', CarbonImmutable::now()->getTimestamp() - config()->integer('queue.connections.database_long.retry_after'))
            ->exists();
        $oldest = DB::table('jobs')->whereNull('reserved_at')
            ->when($longBusy, fn (Builder $query) => $query->where('queue', '!=', $longQueue))
            ->min('available_at');
        if (! is_numeric($oldest)) {
            return self::ok();
        }
        $minutes = (int) floor((CarbonImmutable::now()->getTimestamp() - (int) $oldest) / 60);
        if ($minutes > $limit) {
            return self::problem('fout', "Er wacht al {$minutes} minuten een taak in de wachtrij (drempel {$limit} minuten): de verwerker van de wachtrij draait mogelijk niet. Mails en andere achtergrondtaken blijven liggen.");
        }

        return self::ok();
    }

    /**
     * Failed background jobs of the last hour: above the threshold a warning, above three times it an error.
     *
     * @param  MonitoringConfig  $config
     * @return Result
     */
    private function failedJobs(array $config): array
    {
        $limit = $config['thresholds']['errors_per_hour'];
        $count = DB::table('failed_jobs')->where('failed_at', '>=', CarbonImmutable::now()->subHour())->count();
        if ($count <= $limit) {
            return self::ok();
        }

        return self::problem($count > $limit * 3 ? 'fout' : 'waarschuwing', "{$count} mislukte achtergrondtaken in het laatste uur (drempel {$limit}). De details staan in het serverlog.");
    }

    /**
     * Mail is set up, and (at most once an hour) Microsoft Graph gives a token for it.
     *
     * @return Result
     */
    private function mailCheck(): array
    {
        $credentials = $this->mail->credentials();
        if (! $credentials->complete()) {
            return self::problem('waarschuwing', 'Er is geen mail ingesteld (Beheer > Koppelingen > Microsoft 365): mails en meldingen per mail komen niet aan.');
        }

        $token = $this->cached('mail', $credentials->fingerprint(), function () use ($credentials): array {
            try {
                $this->graph->forget();
                $this->graph->token($credentials);
            } catch (Throwable $error) {
                return self::problem('fout', 'Microsoft Graph weigert de mailkoppeling: '.$error->getMessage().' Controleer Beheer > Koppelingen > Microsoft 365.');
            }

            return self::ok();
        });
        $until = $this->mail->secretUntil();
        if (! $token['ok'] || $until === null || $until->greaterThan(CarbonImmutable::now()->addDays(self::SECRET_WARNING_DAYS))) {
            return $token;
        }

        return self::problem('waarschuwing', 'Het clientgeheim van Microsoft 365 verloopt op '.LocalDay::label($until->toIso8601String()).': daarna gaat er geen mail meer uit, ook geen melding van Bewaking. Richt de koppeling opnieuw in (Beheer > Koppelingen > Microsoft 365).');
    }

    /**
     * When signing in with Microsoft is set up: its client secret must not end within a month (ADR 0186).
     *
     * @return Result
     */
    private function microsoftLogin(): array
    {
        $login = new MicrosoftLogin;
        if (! $login->configured()) {
            return self::skip();
        }
        $until = $login->secretUntil();
        if ($until === null || $until->greaterThan(CarbonImmutable::now()->addDays(self::SECRET_WARNING_DAYS))) {
            return self::ok();
        }

        return self::problem('waarschuwing', 'Het clientgeheim voor Inloggen met Microsoft verloopt op '.LocalDay::label($until->toIso8601String()).': daarna kan iedereen alleen nog met wachtwoord en code inloggen. Richt de koppeling opnieuw in (Beheer > Koppelingen > Microsoft (inloggen)).');
    }

    /**
     * The mailboxes of the aanvragen (ADR 0193), once they are linked: they can be read, and the client secret does not end soon.
     *
     * @return Result
     */
    private function inquiryMail(): array
    {
        if (! InquiryMailbox::configured()) {
            return self::skip();
        }
        foreach (InquiryConversation::state() as $box) {
            // One round that fails is no problem: the next one is two minutes later.
            if ($box['failing_since'] !== null && CarbonImmutable::parse($box['failing_since'])->lessThan(CarbonImmutable::now()->subMinutes(30))) {
                return self::problem('fout', "Het postvak {$box['mailbox']} kan niet goed worden gelezen: {$box['error']} Mail van klanten staat daar nog in de inbox. Kijk bij Beheer > Koppelingen > Websites.");
            }
        }
        $until = InquiryMailbox::secretUntil();
        if ($until === null || $until->greaterThan(CarbonImmutable::now()->addDays(self::SECRET_WARNING_DAYS))) {
            return self::ok();
        }

        return self::problem('waarschuwing', 'Het clientgeheim voor de postvakken van de aanvragen verloopt op '.LocalDay::label($until->toIso8601String()).': daarna komt er geen mail van klanten meer binnen in de Hub. Richt de koppeling opnieuw in (Beheer > Koppelingen > Websites).');
    }

    /**
     * When a Mollie key is set: the web address of the shop must be there too, and (at most once an hour) Mollie must
     * still accept the key.
     *
     * @return Result
     */
    private function mollie(): array
    {
        $settings = new Settings;
        $key = $settings->string('mollieApiKey');
        if ($key === '') {
            return self::skip();
        }
        if ($settings->string('shopPublicUrl') === '') {
            return self::problem('fout', 'Er staat een Mollie-sleutel, maar het webadres van de webshop ontbreekt (Beheer > Instellingen): klanten kunnen niet online betalen.');
        }

        return $this->cached('mollie', hash('sha256', $key), static function () use ($key): array {
            try {
                $response = Http::timeout(10)->withToken($key)->acceptJson()->get('https://api.mollie.com/v2/methods');
            } catch (ConnectionException) {
                return self::problem('waarschuwing', 'Mollie is niet bereikbaar; online betalen werkt mogelijk niet.');
            }
            if (in_array($response->status(), [401, 403], true)) {
                return self::problem('fout', 'Mollie weigert de API-sleutel. Klanten kunnen niet online betalen; vul een geldige sleutel in bij Beheer > Instellingen.');
            }
            if (! $response->successful()) {
                return self::problem('waarschuwing', 'Mollie gaf een fout bij de controle (status '.$response->status().').');
            }

            return self::ok();
        });
    }

    /**
     * The Visma log of the last 24 hours (one query): an unrecovered failed sign-in is an error, repeated failures that
     * did not succeed later a warning. As in the old check.
     *
     * @return Result
     */
    private function visma(): array
    {
        if (! (new VismaSettings(new Settings))->connected()) {
            return self::skip();
        }
        $rows = DB::table('visma_log')
            ->where('tenant_id', $this->tenancy->id())
            ->where('last_at', '>=', CarbonImmutable::now()->subHours(self::VISMA_WINDOW_HOURS))
            ->orderByDesc('last_at')
            ->limit(50)
            ->get(['kind', 'reference', 'ok', 'message', 'repeat_count']);
        $anyOkAfter = false;
        $okAfter = [];
        $loginFailure = null;
        $failures = 0;
        $firstMessage = '';
        foreach ($rows as $row) {
            $kind = is_string($row->kind) ? $row->kind : '';
            $subject = $kind.'|'.(is_string($row->reference) ? $row->reference : '');
            if ((bool) $row->ok) {
                $anyOkAfter = true;
                $okAfter[$subject] = true;

                continue;
            }
            if ($kind === 'aanmelding') {
                if (! $anyOkAfter && $loginFailure === null) {
                    $loginFailure = is_string($row->message) && $row->message !== '' ? $row->message : 'verbind opnieuw';
                }

                continue;
            }
            if (isset($okAfter[$subject])) {
                continue;
            }
            $failures += is_numeric($row->repeat_count) ? max(1, (int) $row->repeat_count) : 1;
            if ($firstMessage === '' && is_string($row->message)) {
                $firstMessage = $row->message;
            }
        }
        if ($loginFailure !== null) {
            return self::problem('fout', "Visma weigert de aanmelding: {$loginFailure}. Verbind opnieuw bij Facturen > Visma.");
        }
        if ($failures >= self::VISMA_REPEATED) {
            return self::problem('waarschuwing', "{$failures} mislukte acties naar Visma in de laatste 24 uur. Laatste fout: ".($firstMessage !== '' ? $firstMessage : 'zie het logboek bij Facturen > Visma').'.');
        }

        return self::ok();
    }

    /**
     * DPD switched on but not complete: labels cannot be made.
     *
     * @return Result
     */
    private function dpd(): array
    {
        $dpd = new DpdSettings(new Settings);
        if (! $dpd->config()['enabled']) {
            return self::skip();
        }
        $missing = $dpd->missing();
        if ($missing !== []) {
            return self::problem('waarschuwing', 'DPD staat aan, maar mist: '.implode(', ', $missing).' (Beheer > Koppelingen > DPD).');
        }

        return self::ok();
    }

    /**
     * Articles with packagings of which none can be chosen by a visitor in the shop (all inactive, or none for everyone):
     * the Verpakking list is then missing on the product card and page (TAK-0135).
     *
     * @return Result
     */
    private function shopPackagings(): array
    {
        $rows = DB::table('article_packagings as p')
            ->join('articles as a', 'a.id', '=', 'p.article_id')
            ->where('p.tenant_id', $this->tenancy->id())
            ->whereNull('a.archived_at')
            ->groupBy('a.id', 'a.code')
            ->havingRaw("count(*) filter (where p.active and p.audience = 'iedereen') = 0")
            ->orderBy('a.code')
            ->limit(11)
            ->pluck('a.code')
            ->all();
        if ($rows === []) {
            return self::ok();
        }
        $shown = array_map(static fn (mixed $code): string => is_scalar($code) ? (string) $code : '', array_slice($rows, 0, 10));
        $more = count($rows) > 10 ? ' en meer' : '';

        return self::problem('waarschuwing', 'Deze artikelen hebben verpakkingen, maar geen enkele is actief en voor iedereen: '.implode(', ', $shown).$more.'. Zet in het blok Verpakkingen een verpakking op Actief met Voor wie = iedereen, anders staat er geen keuzelijst Verpakking in de webshop.');
    }

    /**
     * Links that a migration cleaned before adding a foreign key (Melding: TAK-0199, migration 0646): a link to a work
     * order, web order, quote or plan that no longer existed. The rows are kept in `fk_orphans` (whole row of a deleted
     * reservation, old value of an emptied link). A warning for two weeks after the cleaning, then only the count.
     *
     * @return Result
     */
    private function cleanedLinks(): array
    {
        $orphans = DB::table('fk_orphans')->where('tenant_id', $this->tenancy->id());
        $total = $orphans->count();
        if ($total === 0) {
            return self::ok();
        }
        $deleted = (clone $orphans)->where('action', 'deleted')->count();
        $lastAt = (clone $orphans)->max('created_at');
        $message = "Bij het toevoegen van databasesleutels zijn {$total} koppeling(en) naar een werkorder, webbestelling, offerte of plan die niet meer bestond opgeruimd"
            .($deleted > 0 ? " (waarvan {$deleted} voorraadreservering(en) zonder order verwijderd; die hielden voorraad vast voor niets)" : '')
            .'. Elke opgeruimde rij staat met de oude waarden in de tabel fk_orphans, zodat hij na te gaan en terug te zetten is.';
        $recent = is_string($lastAt) && CarbonImmutable::parse($lastAt)->greaterThan(CarbonImmutable::now()->subDays(14));

        return $recent ? self::problem('waarschuwing', $message) : ['ok' => true, 'info' => $message];
    }

    /**
     * Work orders whose Gereed booked planned material off more than planned (Melding: TAK-0185, before the fix every
     * later save booked it again). Names them with the excess, so the beheerder can book a correction on the article.
     *
     * @return Result
     */
    private function doubleBookedWorkOrders(): array
    {
        $rows = app(DoubleBookedStock::class)->list();
        if ($rows === []) {
            return self::ok();
        }
        $shown = array_map(static fn (array $row): string => $row['number'].' '.$row['code'].' +'.Quantity::format($row['excess']), array_slice($rows, 0, 10));
        $more = count($rows) > 10 ? ' en nog '.(count($rows) - 10).' regel(s)' : '';

        return self::problem('waarschuwing', 'Bij deze werkorders is het geplande materiaal bij Gereed vaker afgeboekt dan gepland (werkorder, artikel, te veel afgeboekt): '.implode(', ', $shown).$more.'. Controleer de voorraad en boek waar nodig een Correctie bij het artikel (Voorraad). Is alles gecorrigeerd of klopt het, dan kun je deze melding negeren; nieuwe dubbele afboekingen ontstaan niet meer.');
    }

    /**
     * The stock against its movements, its purchase layers and the documents that hold it (Melding: TAK-0543). Only reports:
     * the right correction depends on the cause.
     *
     * @return Result
     */
    private function stockAddsUp(): array
    {
        $found = app(StockConsistency::class)->differences();
        $parts = array_filter([
            self::firstTen('Voorraad anders dan de mutaties', array_map(self::levelText(...), $found['movements'])),
            self::firstTen('Voorraad anders dan de partijen waar de waarde uit komt', array_map(self::levelText(...), $found['layers'])),
            self::firstTen('Gereserveerd voor een afgesloten order of werkorder', array_map(static fn (array $row): string => $row['code'].' '.Quantity::format($row['quantity']).' voor '.$row['owner'], $found['reservations'])),
        ]);

        return $parts === [] ? self::ok() : self::problem('waarschuwing', implode(' ', $parts).' Er is niets automatisch aangepast. Zoek het artikel op in Artikelen > Mutaties en boek waar nodig een telling.');
    }

    /** @param  array{code: string, on_hand: int, expected: int}  $row */
    private static function levelText(array $row): string
    {
        return $row['code'].' '.Quantity::format($row['on_hand']).' in plaats van '.Quantity::format($row['expected']);
    }

    /** @param  list<string>  $lines */
    private static function firstTen(string $title, array $lines): string
    {
        return $lines === [] ? '' : $title.': '.implode(', ', array_slice($lines, 0, 10)).(count($lines) > 10 ? ' en nog '.(count($lines) - 10) : '').'.';
    }

    /**
     * The outcome of a costly external check, reused for an hour as long as the configuration (fingerprint, a hash,
     * never the secret itself) stays the same.
     *
     * @param  Closure(): Result  $run
     * @return Result
     */
    private function cached(string $key, string $fingerprint, Closure $run): array
    {
        $cached = $this->settings->state()['external'][$key] ?? null;
        if ($cached !== null && $cached['fingerprint'] === $fingerprint && $cached['at'] !== ''
            && CarbonImmutable::parse($cached['at'])->addMinutes(self::EXTERNAL_CACHE_MINUTES)->isFuture()) {
            return $cached['ok'] ? self::ok() : self::problem($cached['severity'], $cached['message']);
        }
        $result = $run();
        $external = $this->settings->state()['external'];
        $external[$key] = [
            'fingerprint' => $fingerprint, 'at' => CarbonImmutable::now()->toIso8601String(), 'ok' => $result['ok'],
            'severity' => $result['severity'] ?? '', 'message' => MonitoringText::redact($result['message'] ?? '', 500),
        ];
        $this->settings->saveState(['external' => $external]);

        return $result;
    }

    /**
     * An update replaces the app but not the compose files and server tasks on the server. When this version came with newer
     * ones, the server keeps working the old way until somebody brings them up to date (Melding: TAK-0539).
     *
     * @return Result
     */
    private function serverFiles(): array
    {
        return match ($this->systemUpdate->serverFilesBehind()) {
            null => ['ok' => true, 'skip' => true, 'info' => 'De server meldt niet of zijn bestanden bij deze versie horen'],
            false => ['ok' => true, 'info' => 'De serverbestanden horen bij deze versie'],
            true => $this->problem('waarschuwing', 'De servertaken lopen achter op deze versie van de app. Draai op de server zelf (de VPS): sudo aquatech-servertaken bijwerken. De app herstart daarbij één keer.'),
        };
    }

    /**
     * Restarts of the stack's containers (app, queue, web, ...) since the previous round, from the host's own
     * measurement in status.json (the app cannot see Docker; Melding: TAK-0311). A restart after a crash or the memory
     * limit is otherwise silent: Docker starts the container again. Out of memory is an error, another restart a
     * warning; the next round without a new restart closes it. Counts start again at 0 when a container is recreated
     * (an update), which is never a restart.
     *
     * @param  MonitoringConfig  $config
     * @return Result
     */
    private function containers(array $config): array
    {
        $now = $this->systemUpdate->containers();
        if ($now === []) {
            return self::skip();
        }
        $previous = Cache::get(self::CONTAINERS_CACHE_KEY);
        Cache::forever(self::CONTAINERS_CACHE_KEY, $now);
        if (! is_array($previous)) {
            return self::ok();
        }
        $restarted = [];
        $outOfMemory = false;
        foreach ($now as $name => $state) {
            $earlier = $previous[$name] ?? null;
            $before = is_array($earlier) ? ($earlier['restarts'] ?? null) : null;
            if (is_int($before) && $state['restarts'] > $before) {
                $count = $state['restarts'] - $before;
                $restarted[] = "{$name} ({$count}x".($state['oom'] ? ', geheugen vol' : '').')';
                $outOfMemory = $outOfMemory || $state['oom'];
            }
        }
        if ($restarted === []) {
            return self::ok();
        }
        $message = 'Opnieuw gestart sinds de vorige controle: '.implode(', ', $restarted).'.';

        return $outOfMemory
            ? self::problem('fout', $message.' Een onderdeel liep tegen zijn geheugengrens (mem_limit in ops/compose.yaml); kijk in de serverlogboeken welk verzoek of welke taak dat deed.')
            : self::problem('waarschuwing', $message.' Kijk in de serverlogboeken waarom het onderdeel stopte.');
    }

    /** @return Result */
    private static function ok(): array
    {
        return ['ok' => true];
    }

    /** @return Result */
    private static function skip(): array
    {
        return ['ok' => true, 'skip' => true];
    }

    /** @return Result */
    private static function problem(string $severity, string $message): array
    {
        return ['ok' => false, 'severity' => $severity, 'message' => $message];
    }

    /** Whether a moment of the host is missing or older than so many minutes. */
    private static function olderThanMinutes(string $moment, int $minutes): bool
    {
        return $moment === '' || CarbonImmutable::parse($moment)->lessThan(CarbonImmutable::now()->subMinutes($minutes));
    }
}
