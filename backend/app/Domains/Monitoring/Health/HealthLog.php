<?php

namespace App\Domains\Monitoring\Health;

use App\Domains\Logboek\AppLog;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The store behind GET /health/logs (Melding: TAK-0314). Every entry is scrubbed before it is stored: the Logboek's
 * cleaning (secrets, e-mail addresses, IBANs), plus phone numbers and long token-like strings; a database error keeps
 * only its SQLSTATE (its message holds the SQL with the values). Context keeps only numbers, booleans and the
 * exception class, never free text. Never throws: a failure to store is dropped, so logging cannot break a request.
 *
 * @phpstan-type Entry array{id: string, level: string, time: string, message: string, fingerprint: string, context?: array<string, int|float|bool|string>}
 */
final class HealthLog
{
    public const int MAX_ENTRIES = 5000;

    public const int MAX_DAYS = 30;

    public const int MAX_LIMIT = 100;

    private const int MAX_MESSAGE = 500;

    private const int MAX_CONTEXT = 10;

    /**
     * Repeated unhandled errors (Melding: TAK-0318): the same exception (same fingerprint) at `error` this many times
     * within the window adds one `critical` entry, so the dashboard (default min_level critical) only hears of a 500
     * when it keeps happening. At most one such entry per kind per window.
     */
    public const int REPEAT_THRESHOLD = 5;

    public const int REPEAT_WINDOW_MINUTES = 10;

    /** Fingerprint prefix of an escalated entry: `http.500.<fingerprint of the exception>`. */
    public const string REPEAT_PREFIX = 'http.500.';

    /** Phone numbers: +31 6 12345678, 06-12345678, 0341 123 456, (0341) 123456. */
    private const string PHONE = '/(?<![\w.+])(?:\+\d{1,3}[\s.-]?\(?0?\)?|\(?0)\d{1,4}\)?(?:[\s.-]?\d{2,4}){2,3}(?![\w.])/';

    /** Long strings that look like a key or token (hex, base64, base64url), 32 characters or more. */
    private const string TOKEN_LIKE = '/[A-Za-z0-9+\/_=-]{32,}/';

    /** The Logboek error code in front of a reported error: different per occurrence, so not part of the fingerprint. */
    private const string ERROR_ID = '/^\[fout [0-9a-f]{8}\]\s*/';

    /** Guards against a store failure that logs again while storing. */
    private static bool $writing = false;

    /**
     * @param  array<array-key, mixed>  $context
     */
    public function record(string $level, string $message, array $context = []): void
    {
        if (self::$writing || ! in_array($level, HealthLogEntry::LEVELS, true)) {
            return;
        }
        self::$writing = true;
        try {
            $exception = ($context['exception'] ?? null) instanceof Throwable ? $context['exception'] : null;
            $fingerprint = self::fingerprint($message, $exception);
            $clean = self::context($context, $exception);
            HealthLogEntry::query()->create([
                'level' => $level,
                'logged_at' => CarbonImmutable::now(),
                'message' => self::scrub($message),
                'fingerprint' => $fingerprint,
                'context' => $clean ?: null,
            ]);
            if ($level === 'error' && $exception !== null) {
                $this->escalateWhenRepeated($message, $fingerprint, $clean);
            }
        } catch (Throwable) {
            // Dropped on purpose: the file log already has the line.
        } finally {
            self::$writing = false;
        }
    }

    /**
     * Adds one `critical` entry when the same exception was stored at `error` REPEAT_THRESHOLD times or more within
     * the window and no escalated entry of that kind exists in the window yet.
     *
     * @param  array<string, int|float|bool|string>  $context
     */
    private function escalateWhenRepeated(string $message, string $fingerprint, array $context): void
    {
        $since = CarbonImmutable::now()->subMinutes(self::REPEAT_WINDOW_MINUTES);
        $count = HealthLogEntry::query()->where('fingerprint', $fingerprint)->where('level', 'error')->where('logged_at', '>=', $since)->count();
        if ($count < self::REPEAT_THRESHOLD) {
            return;
        }
        $escalated = self::REPEAT_PREFIX.$fingerprint;
        // A short lock makes check-and-add atomic, so two requests past the threshold at once add one entry, not two.
        $store = Cache::store('file')->getStore();
        if (! $store instanceof LockProvider) {
            return;
        }
        $store->lock('health-escalate:'.$escalated, 5)->get(function () use ($escalated, $since, $count, $message, $context): void {
            if (HealthLogEntry::query()->where('fingerprint', $escalated)->where('logged_at', '>=', $since)->exists()) {
                return;
            }
            HealthLogEntry::query()->create([
                'level' => 'critical',
                'logged_at' => CarbonImmutable::now(),
                'message' => self::scrub('Repeated server error ('.$count.'x in '.self::REPEAT_WINDOW_MINUTES.' min): '.$message),
                'fingerprint' => $escalated,
                'context' => array_slice($context, 0, self::MAX_CONTEXT - 2, true) + ['count' => $count, 'window_minutes' => self::REPEAT_WINDOW_MINUTES],
            ]);
        });
    }

    /** A message without secrets, personal data or SQL values, at most 500 characters. */
    public static function scrub(string $message): string
    {
        $text = (string) preg_replace('/\bSQL: .*$/s', 'SQL: ***', $message);
        $text = AppLog::clean($text, self::MAX_MESSAGE * 2);
        $text = (string) preg_replace([self::TOKEN_LIKE, self::PHONE], ['***', '***'], $text);

        return mb_substr(trim($text), 0, self::MAX_MESSAGE);
    }

    /**
     * Names the kind of problem, not the occurrence: an exception by its class and where it was thrown (hashed, so no
     * path leaves the app), any other message by its text with numbers, ids and the error code taken out.
     */
    public static function fingerprint(string $message, ?Throwable $exception = null): string
    {
        if ($exception !== null) {
            $where = str_replace(base_path(), '', $exception->getFile()).':'.$exception->getLine();

            return mb_substr(class_basename($exception), 0, 98).'.'.substr(hash('sha256', $exception::class.'|'.$where), 0, 12);
        }
        $shape = (string) preg_replace(
            ['/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', '/\d+/', '/\s+/'],
            ['#', '#', ' '],
            (string) preg_replace(self::ERROR_ID, '', $message),
        );

        return 'log.'.substr(hash('sha256', mb_strtolower(trim($shape))), 0, 12);
    }

    /**
     * Small and flat: the exception class and numeric or boolean values only.
     *
     * @param  array<array-key, mixed>  $context
     * @return array<string, int|float|bool|string>
     */
    private static function context(array $context, ?Throwable $exception): array
    {
        $clean = $exception !== null ? ['exception' => class_basename($exception)] : [];
        foreach ($context as $key => $value) {
            if (count($clean) >= self::MAX_CONTEXT) {
                break;
            }
            if (is_string($key) && preg_match('/^[a-z][a-z0-9_]{0,39}$/i', $key) === 1 && (is_int($value) || is_float($value) || is_bool($value))) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /**
     * Entries at `minLevel` or higher, oldest first, after the cursor (or from `since` on the first call).
     *
     * @return array{entries: list<Entry>, next_cursor: string|null}
     */
    public function read(string $minLevel, ?string $cursor, ?CarbonImmutable $since, int $limit): array
    {
        $levels = array_slice(HealthLogEntry::LEVELS, (int) array_search($minLevel, HealthLogEntry::LEVELS, true));
        $query = HealthLogEntry::query()->whereIn('level', $levels)->orderBy('seq')->limit(min(max($limit, 1), self::MAX_LIMIT));
        if ($cursor !== null) {
            $query->where('seq', '>', (int) $cursor);
        } elseif ($since !== null) {
            $query->where('logged_at', '>=', $since);
        }
        $rows = $query->get(['id', 'seq', 'level', 'logged_at', 'message', 'fingerprint', 'context']);

        $entries = [];
        foreach ($rows as $row) {
            $entry = [
                'id' => $row->id,
                'level' => $row->level,
                'time' => $row->logged_at->utc()->format('Y-m-d\TH:i:s\Z'),
                'message' => $row->message,
                'fingerprint' => $row->fingerprint,
            ];
            if (is_array($row->context) && $row->context !== []) {
                $entry['context'] = $row->context;
            }
            $entries[] = $entry;
        }
        $last = $rows->last();

        return ['entries' => $entries, 'next_cursor' => $last !== null ? (string) $last->seq : $cursor];
    }

    /** Removes entries older than 30 days and everything beyond the newest 5,000. Returns the number removed. */
    public function prune(): int
    {
        $removed = HealthLogEntry::query()->where('logged_at', '<', CarbonImmutable::now()->subDays(self::MAX_DAYS))->delete();
        $boundary = HealthLogEntry::query()->orderByDesc('seq')->skip(self::MAX_ENTRIES - 1)->value('seq');
        $beyond = is_numeric($boundary) ? HealthLogEntry::query()->where('seq', '<', (int) $boundary)->delete() : 0;

        return (is_int($removed) ? $removed : 0) + (is_int($beyond) ? $beyond : 0);
    }
}
