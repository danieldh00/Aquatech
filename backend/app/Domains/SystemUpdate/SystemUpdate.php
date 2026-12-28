<?php

namespace App\Domains\SystemUpdate;

use App\Domains\News\ReleaseNotes;
use Carbon\CarbonImmutable;
use Exception;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;

/**
 * The link with the host (ADR 0147, servertaak 0006): the app rolls out nothing itself, it has no Docker socket and no
 * root. The host writes `status.json` (running and available build, last check, a failed check) and `run.json` (state of
 * the last roll-out) in a directory that is read-only here; the app writes `request.json` (check or install) and
 * `policy.json` (automatic on/off, roll-out window) in the one directory it may write to. A path unit on the host
 * starts the work when `request.json` appears.
 *
 * Nothing the host wrote is trusted blindly (everything is cleaned), and the host trusts nothing in the request
 * directory: it installs only the build it resolved itself. A build is the short commit of the image (7 to 40 hex).
 */
final class SystemUpdate
{
    public const string BUILD = '/^[0-9a-f]{7,40}$/';

    private const int MAX_FILE_BYTES = 65536;

    /** A roll-out that says `bezig` for longer than this counts as interrupted (power cut, reboot). */
    private const int RUN_MAX_SECONDS = 1800;

    /** A manual check that the host has not answered within this time stops showing as "checking". */
    private const int CHECK_MAX_SECONDS = 180;

    /** A second manual check within this time reuses the first (nobody can flood the host). */
    private const int CHECK_MIN_GAP_SECONDS = 10;

    private const array STATES = ['idle', 'bezig', 'geslaagd', 'mislukt', 'geweigerd'];

    private const array STEPS = ['ophalen', 'onderhoud', 'back-up', 'herstarten', 'controleren', 'terugzetten', 'klaar'];

    /** The roll-out window when none is set (the same default as the old application). */
    public const array DEFAULT_WINDOW = ['start' => '22:00', 'end' => '06:00'];

    public function __construct(private readonly ?string $statusDir = null, private readonly ?string $requestDir = null, private readonly ?ReleaseNotes $releaseNotes = null) {}

    /** Whether this server is set up for updating from the app (both directories exist). */
    public function configured(): bool
    {
        return $this->status() !== '' && $this->request() !== '';
    }

    /**
     * Everything the screen needs.
     *
     * @return array<string, mixed>
     */
    public function view(): array
    {
        if (! $this->configured()) {
            return ['configured' => false, 'running' => $this->runningBuild()];
        }
        $status = $this->hostStatus();
        $running = $this->runningBuild();
        $current = $status['current'] ?? $running;
        $available = $status['available'];
        $newer = $available !== null && $available !== $current;
        $checkedAt = $status['checkedAt'];
        $lastCheck = $this->lastCheckAt();
        $checking = $lastCheck !== null
            && ($checkedAt === null || $checkedAt < $lastCheck)
            && CarbonImmutable::now()->diffInSeconds($lastCheck, true) < self::CHECK_MAX_SECONDS;

        return [
            'configured' => true,
            'running' => $current,
            'running_label' => $this->label($current),
            'available' => $available,
            'available_label' => $available === $current ? $this->label($available) : $available,
            'newer' => $newer,
            'channel' => $status['channel'],
            'check_error' => $status['checkError'],
            'disk_free_pct' => $status['diskFreePct'],
            'disk_free_gb' => $status['diskFreeGb'],
            'status' => $status['run'] + ['checked_at' => $checkedAt?->toIso8601String()],
            'pending' => $this->pending(),
            'auto' => $this->auto(),
            'window' => $this->window(),
            'checking' => $checking,
            'host_tasks' => $this->hostTasks(),
            'downtime' => $this->downtime(),
        ];
    }

    /**
     * Asks the host to install the build the screen showed.
     *
     * @return array{error?: string, message?: string, status?: int, request?: array<string, string>}
     */
    public function requestInstall(string $build, string $userId, string $byName): array
    {
        $current = $this->view();
        $refused = $this->refusal($current);
        if ($refused !== null) {
            return $refused;
        }
        if (($current['newer'] ?? false) !== true) {
            return ['error' => 'no_update', 'message' => 'Er is geen nieuwere versie beschikbaar.', 'status' => 409];
        }
        if ($build !== $current['available']) {
            return ['error' => 'version_changed', 'message' => 'Er staat intussen een andere versie klaar. Vernieuw de pagina.', 'status' => 409];
        }
        $entry = [
            'id' => (string) Str::uuid(),
            'version' => $build,
            'requestedAt' => CarbonImmutable::now()->toIso8601String(),
            'by' => $userId,
            'byName' => $this->text($byName, 80),
        ];
        $this->write('request.json', $entry);

        return ['request' => $entry];
    }

    /**
     * Asks the host to look for a new version now (nothing is installed).
     *
     * @return array{error?: string, message?: string, status?: int, started?: bool}
     */
    public function requestCheck(string $userId, string $byName): array
    {
        $current = $this->view();
        $refused = $this->refusal($current);
        if ($refused !== null) {
            return $refused;
        }
        $last = $this->lastCheckAt();
        // A running check, or one that has just been asked for, is reused.
        if (($current['checking'] ?? false) === true || ($last !== null && CarbonImmutable::now()->diffInSeconds($last, true) < self::CHECK_MIN_GAP_SECONDS)) {
            return ['started' => false];
        }
        $now = CarbonImmutable::now()->startOfSecond();
        cache()->put('system-update.last-check', $now->toIso8601String(), 300);
        $this->write('request.json', [
            'id' => (string) Str::uuid(),
            'check' => true,
            'requestedAt' => $now->toIso8601String(),
            'by' => $userId,
            'byName' => $this->text($byName, 80),
        ]);

        return ['started' => true];
    }

    /** Withdraws a request the host has not picked up yet. Returns false when there was none. */
    public function cancel(): bool
    {
        if (! $this->configured() || $this->pending() === null) {
            return false;
        }
        File::delete($this->request().'/request.json');

        return true;
    }

    /** Automatic updating on or off (the host reads `policy.json` every round). */
    public function setAuto(bool $enabled): void
    {
        $this->write('policy.json', [...$this->read($this->request(), 'policy.json') ?? [], 'auto' => $enabled]);
    }

    /** The roll-out window for automatic updating (Europe/Amsterdam); "Nu updaten" always goes at once. */
    public function setWindow(bool $enabled, string $start, string $end): void
    {
        $this->write('policy.json', [...$this->read($this->request(), 'policy.json') ?? [], 'windowEnabled' => $enabled, 'windowStart' => $start, 'windowEnd' => $end]);
    }

    /**
     * Whether a clock time lies inside a window; a window across midnight works, start equal to end is always open
     * (the same rule as the host script).
     */
    public static function inWindow(string $start, string $end, string $clock): bool
    {
        if ($start === $end) {
            return true;
        }

        return $start < $end ? ($clock >= $start && $clock < $end) : ($clock >= $start || $clock < $end);
    }

    /**
     * The state of the roll-out window.
     *
     * @return array{enabled: bool, start: string, end: string, open: bool}
     */
    public function window(): array
    {
        $policy = $this->read($this->request(), 'policy.json') ?? [];
        $start = $this->clock($policy['windowStart'] ?? null) ?? self::DEFAULT_WINDOW['start'];
        $end = $this->clock($policy['windowEnd'] ?? null) ?? self::DEFAULT_WINDOW['end'];
        $enabled = ($policy['windowEnabled'] ?? false) === true;
        $now = CarbonImmutable::now('Europe/Amsterdam')->format('H:i');

        return ['enabled' => $enabled, 'start' => $start, 'end' => $end, 'open' => ! $enabled || self::inWindow($start, $end, $now)];
    }

    /** Automatic updating; on by default (also when nothing is stored). */
    public function auto(): bool
    {
        return ! (($this->read($this->request(), 'policy.json')['auto'] ?? true) === false);
    }

    /**
     * The request the host has not picked up yet, or null.
     *
     * @return array{id: string, kind: string, version: ?string, requested_at: ?string, by: string}|null
     */
    public function pending(): ?array
    {
        $raw = $this->read($this->request(), 'request.json');
        if ($raw === null) {
            return null;
        }
        $check = ($raw['check'] ?? false) === true;
        $version = $this->build($raw['version'] ?? null);
        if (! $check && $version === null) {
            return null;
        }

        return [
            'id' => $this->text($raw['id'] ?? '', 40),
            'kind' => $check ? 'controle' : 'installatie',
            'version' => $version,
            'requested_at' => $this->time($raw['requestedAt'] ?? null)?->toIso8601String(),
            'by' => $this->text($raw['byName'] ?? '', 80),
        ];
    }

    /**
     * Restart counts of the stack's containers as the host measured them (status.json `containers`, written by the
     * update timer every 15 minutes; Melding: TAK-0311). Keyed by compose service; empty when the host does not report
     * them. `oom` = the last stop was the kernel's out-of-memory killer.
     *
     * @return array<string, array{restarts: int, oom: bool}>
     */
    public function containers(): array
    {
        $listed = ($this->read($this->status(), 'status.json') ?? [])['containers'] ?? null;
        if (! is_array($listed) || ! array_is_list($listed)) {
            return [];
        }
        $containers = [];
        foreach (array_slice($listed, 0, 30) as $container) {
            if (! is_array($container)) {
                continue;
            }
            $name = $container['name'] ?? null;
            $restarts = $container['restarts'] ?? null;
            if (is_string($name) && preg_match('/^[a-z0-9_.-]{1,40}$/', $name) === 1 && is_int($restarts) && $restarts >= 0) {
                $containers[$name] = ['restarts' => $restarts, 'oom' => ($container['oom'] ?? false) === true];
            }
        }

        return $containers;
    }

    /**
     * Whether the server files (compose files, server tasks) are older than the app that runs, as the host compared them
     * (`opsBehind` in status.json; Melding: TAK-0539). Null when the host cannot tell or does not report it.
     */
    public function serverFilesBehind(): ?bool
    {
        $behind = ($this->read($this->status(), 'status.json') ?? [])['opsBehind'] ?? null;

        return is_bool($behind) ? $behind : null;
    }

    /**
     * How long the site was away at the last update (`stilstand.json`, measured by servertaak 0002), or null.
     *
     * @return array{seconds: int, at: string}|null
     */
    private function downtime(): ?array
    {
        $file = $this->read($this->status(), 'stilstand.json') ?? [];
        $at = $this->time($file['at'] ?? null);
        $seconds = $file['seconds'] ?? null;

        return $at !== null && is_int($seconds) && $seconds >= 0 && $seconds < 86400 ? ['seconds' => $seconds, 'at' => $at->toIso8601String()] : null;
    }

    /**
     * The numbered server tasks of a stand-alone server (the VPS, Melding: TAK-0335): the list ships with the app
     * (resources/servertaken/vps.txt, the same file the starter deploy/vps/servertaken.sh reads), the starter records
     * what is done in `host-tasks.json`. Null on a server next to a Proxmox host (apps01): its ledger is not shared
     * with the app. A stand-alone server is recognised by that ledger or by its WAL archive (`wal.json`, ADR 0165).
     *
     * @return list<array{id: string, title: string, done_at: ?string}>|null
     */
    public function hostTasks(): ?array
    {
        $ledger = $this->read($this->status(), 'host-tasks.json');
        if ($ledger === null && $this->read($this->status(), 'wal.json') === null) {
            return null;
        }
        $done = is_array($ledger['done'] ?? null) ? $ledger['done'] : [];
        $tasks = [];
        foreach (explode("\n", File::get(resource_path('servertaken/vps.txt'))) as $line) {
            if (preg_match('/^(\d{3}-[a-z0-9-]+)\|(.+)$/', trim($line), $match) === 1) {
                $tasks[] = ['id' => $match[1], 'title' => $match[2], 'done_at' => $this->time($done[$match[1]] ?? null)?->toIso8601String()];
            }
        }

        return $tasks;
    }

    /**
     * What `status.json` and `run.json` of the host say, cleaned.
     *
     * @return array{current: ?string, available: ?string, checkedAt: ?CarbonImmutable, channel: string, checkError: string, diskFreePct: ?int, diskFreeGb: ?int, run: array<string, mixed>}
     */
    private function hostStatus(): array
    {
        $status = $this->read($this->status(), 'status.json') ?? [];
        $run = $this->read($this->status(), 'run.json') ?? [];
        $state = in_array($run['state'] ?? null, self::STATES, true) ? (string) $run['state'] : 'idle';
        $started = $this->time($run['startedAt'] ?? null);
        $finished = $this->time($run['finishedAt'] ?? null);
        $message = $this->text($run['message'] ?? '', 300);
        $step = in_array($run['step'] ?? null, self::STEPS, true) ? (string) $run['step'] : null;
        // A hard-stopped script leaves `bezig` behind; after the maximum that counts as interrupted, otherwise every
        // new request would stop at "there is already an update running".
        if ($state === 'bezig' && ($started === null || CarbonImmutable::now()->diffInSeconds($started, true) >= self::RUN_MAX_SECONDS)) {
            $state = 'mislukt';
            $step = 'klaar';
            $finished = $started?->addSeconds(self::RUN_MAX_SECONDS) ?? $this->fileTime('run.json');
            $message = 'De update is onderbroken. Controleer de server.';
        }

        return [
            'current' => $this->build($status['current'] ?? null),
            'available' => $this->build($status['available'] ?? null),
            'checkedAt' => $this->time($status['checkedAt'] ?? null),
            'channel' => $this->text($status['channel'] ?? '', 20),
            'checkError' => $this->text($status['checkError'] ?? '', 300),
            'diskFreePct' => is_int($status['diskFreePct'] ?? null) && $status['diskFreePct'] >= 0 && $status['diskFreePct'] <= 100 ? $status['diskFreePct'] : null,
            'diskFreeGb' => is_int($status['diskFreeGb'] ?? null) && $status['diskFreeGb'] >= 0 && $status['diskFreeGb'] <= 1_000_000 ? $status['diskFreeGb'] : null,
            'run' => [
                'state' => $state,
                'step' => $step,
                'version' => $this->build($run['version'] ?? null),
                'request_id' => is_string($run['requestId'] ?? null) && preg_match('/^[0-9a-f-]{36}$/', $run['requestId']) === 1 ? $run['requestId'] : null,
                'started_at' => $started?->toIso8601String(),
                'finished_at' => $finished?->toIso8601String(),
                'message' => $message,
                'automatic' => ($run['automatic'] ?? false) === true,
            ],
        ];
    }

    /**
     * The common refusals: a roll-out is running or a request is already waiting.
     *
     * @param  array<string, mixed>  $current
     * @return array{error: string, message: string, status: int}|null
     */
    private function refusal(array $current): ?array
    {
        if (($current['configured'] ?? false) !== true) {
            return ['error' => 'not_configured', 'message' => 'Updaten vanuit de app is op deze server niet ingericht.', 'status' => 501];
        }
        /** @var array<string, mixed> $run */
        $run = $current['status'];
        if (($run['state'] ?? '') === 'bezig') {
            return ['error' => 'busy', 'message' => 'Er loopt al een update.', 'status' => 409];
        }
        if ($current['pending'] !== null) {
            return ['error' => 'pending', 'message' => 'Er staat al een aanvraag open; de server begint zo.', 'status' => 409];
        }

        return null;
    }

    /** "1.77.9 (build 35dd972)" for the build that runs, from the version log of this image. */
    private function label(?string $build): ?string
    {
        if ($build === null) {
            return null;
        }
        try {
            return ($this->releaseNotes ?? app(ReleaseNotes::class))->buildLabel($build);
        } catch (Exception) {
            return $build;
        }
    }

    /** The build the app runs (APP_VERSION is `0.0.0-<commit>`), shortened to 7 characters. */
    public function runningBuild(): ?string
    {
        $version = config('app.version');
        if (is_string($version) && preg_match('/^0\.0\.0-([0-9a-f]{7,40})$/', $version, $match) === 1) {
            return substr($match[1], 0, 7);
        }

        return null;
    }

    private function status(): string
    {
        return $this->directory($this->statusDir ?? config('filesystems.update_status'));
    }

    private function request(): string
    {
        return $this->directory($this->requestDir ?? config('filesystems.update_request'));
    }

    private function directory(mixed $path): string
    {
        return is_string($path) && $path !== '' && is_dir($path) && ! is_link($path) ? rtrim($path, '/') : '';
    }

    /**
     * A small JSON file from a shared directory. A symlink, a huge or a broken file counts as absent.
     *
     * @return array<string, mixed>|null
     */
    private function read(string $directory, string $name): ?array
    {
        $path = $directory.'/'.$name;
        if ($directory === '' || is_link($path) || ! is_file($path) || (int) filesize($path) > self::MAX_FILE_BYTES) {
            return null;
        }
        try {
            $parsed = json_decode((string) file_get_contents($path), true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! is_array($parsed) || array_is_list($parsed)) {
            return null;
        }

        /** @var array<string, mixed> $parsed */
        return $parsed;
    }

    /**
     * Writes a file in the request directory in one go (temporary file, then rename), so the host never reads half a
     * file. The mode is group-readable so root can always read it.
     *
     * @param  array<string, mixed>  $value
     */
    private function write(string $name, array $value): void
    {
        $directory = $this->request();
        $temporary = $directory.'/.'.$name.'.'.bin2hex(random_bytes(6)).'.tmp';
        file_put_contents($temporary, json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        chmod($temporary, 0640);
        if (! rename($temporary, $directory.'/'.$name)) {
            File::delete($temporary);
            throw new RuntimeException('Kon '.$name.' niet schrijven.');
        }
    }

    /** The moment of the last manual check this app asked for (kept in the cache: the host removes the request file). */
    private function lastCheckAt(): ?CarbonImmutable
    {
        $value = cache()->get('system-update.last-check');

        return is_string($value) ? $this->time($value) : null;
    }

    private function build(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::BUILD, $value) === 1 ? $value : null;
    }

    private function clock(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1 ? $value : null;
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || strlen($value) > 40) {
            return null;
        }
        try {
            return CarbonImmutable::parse($value);
        } catch (Exception) {
            return null;
        }
    }

    private function fileTime(string $name): ?CarbonImmutable
    {
        $mtime = @filemtime($this->status().'/'.$name);

        return $mtime === false ? null : CarbonImmutable::createFromTimestamp($mtime);
    }

    private function text(mixed $value, int $max): string
    {
        if (! is_string($value)) {
            return '';
        }

        return mb_substr(trim((string) preg_replace('/[\x00-\x1f\x7f]/u', ' ', $value)), 0, $max);
    }
}
