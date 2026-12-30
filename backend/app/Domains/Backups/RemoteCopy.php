<?php

namespace App\Domains\Backups;

use App\Domains\Settings\Settings;
use Carbon\CarbonImmutable;

/**
 * The copies of the backups at home (ADR 0184, servertaak 0026): a machine there fetches every new backup through the
 * pull API within the hour, keeps it and reports each round. The app keeps the last report and the moment of the last
 * good one; the time is that of the app, so a wrong clock at home hides nothing.
 *
 * @phpstan-type Copy array{state: string, message: string, reported_at: string, first_at: string, last_ok_at: string, newest_dump: string, newest_base: string, dumps: int, bases: int, wal: int, used_mb: int, free_mb: int, master_key: string, app_key: string}
 */
final class RemoteCopy
{
    public const array STATES = ['ok', 'fout'];

    /** A round runs every hour; without a good one for this long something is really wrong, not just an update or a restart. */
    public const int MAX_AGE_HOURS = 24;

    private const string SETTING = 'backupRemoteCopy';

    /** Whether a recovery key at home is the one this server uses, by fingerprint (Melding: TAK-0581). */
    public const string KEY_SAME = 'gelijk';

    public const string KEY_DIFFERENT = 'anders';

    public const string KEY_UNKNOWN = 'onbekend';

    private const array COUNTS = ['dumps', 'bases', 'wal', 'used_mb', 'free_mb'];

    public function __construct(private readonly Settings $settings) {}

    /**
     * Keeps the report of a round (validated by CopyResultRequest).
     *
     * @param  array<array-key, mixed>  $report
     */
    public function record(array $report): void
    {
        $now = CarbonImmutable::now()->utc()->format('Y-m-d\TH:i:s\Z');
        $ok = ($report['state'] ?? '') === 'ok';
        $before = $this->last();
        $this->settings->set(self::SETTING, [
            ...$report, 'reported_at' => $now, 'first_at' => $before['first_at'] ?? $now, 'last_ok_at' => $ok ? $now : ($before['last_ok_at'] ?? ''),
        ]);
    }

    /**
     * The last report, or null when no copy was ever set up.
     *
     * @return Copy|null
     */
    public function last(): ?array
    {
        $stored = $this->settings->array(self::SETTING);
        if (! is_string($stored['reported_at'] ?? null)) {
            return null;
        }
        $text = static fn (string $key): string => is_string($stored[$key] ?? null) ? $stored[$key] : '';
        $counts = array_map(static fn (string $key): int => is_int($stored[$key] ?? null) ? $stored[$key] : 0, array_combine(self::COUNTS, self::COUNTS));

        return [
            'state' => $text('state'), 'message' => $text('message'), 'reported_at' => $text('reported_at'),
            'first_at' => $text('first_at'), 'last_ok_at' => $text('last_ok_at'),
            'newest_dump' => $text('newest_dump'), 'newest_base' => $text('newest_base'),
            'dumps' => $counts['dumps'], 'bases' => $counts['bases'], 'wal' => $counts['wal'], 'used_mb' => $counts['used_mb'], 'free_mb' => $counts['free_mb'],
            'master_key' => $text('master_key'), 'app_key' => $text('app_key'),
        ];
    }

    /**
     * How the keys at home compare with those of this server. Unknown while one of the two sides does not report it: an
     * older script at home, no app key there yet, or no copies at all.
     *
     * @return array{master: string, app: string}
     */
    public function keys(BackupHost $host): array
    {
        $last = $this->last();

        return [
            'master' => self::compare($last['master_key'] ?? '', $host->masterKeyFingerprint()),
            'app' => self::compare($last['app_key'] ?? '', KeyProof::fingerprint()),
        ];
    }

    private static function compare(string $home, string $server): string
    {
        return match (true) {
            $home === '' || $server === '' => self::KEY_UNKNOWN,
            $home === $server => self::KEY_SAME,
            default => self::KEY_DIFFERENT,
        };
    }

    /** Whether the last good round is too long ago, counted from the first report until one succeeded; false when no copy was ever set up. */
    public function overdue(): bool
    {
        $last = $this->last();

        return $last !== null && self::tooOld($last['last_ok_at'] === '' ? $last['first_at'] : $last['last_ok_at']);
    }

    /** Whether the machine at home stopped reporting: then its last message says nothing about now. */
    public function silent(): bool
    {
        $last = $this->last();

        return $last !== null && self::tooOld($last['reported_at']);
    }

    private static function tooOld(string $moment): bool
    {
        return CarbonImmutable::parse($moment)->lessThan(CarbonImmutable::now()->subHours(self::MAX_AGE_HOURS));
    }
}
