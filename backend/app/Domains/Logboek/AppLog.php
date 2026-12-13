<?php

namespace App\Domains\Logboek;

use App\Domains\Monitoring\MonitoringText;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Writes a line in the Logboek. Never throws: a logging failure must not break the request or job that caused it, it
 * goes to the file log instead. Every text is cleaned first (secrets by MonitoringText::redact, then e-mail addresses
 * and IBANs); keys that look like a password or token never keep their value.
 */
final class AppLog
{
    private const int MAX_MESSAGE = 500;

    private const string SENSITIVE_KEY = '/pass|wachtwoord|token|secret|authorization|cookie|api[_-]?key|iban|e-?mail/i';

    private const string EMAIL = '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/';

    private const string IBAN = '/\b[A-Z]{2}\d{2}(?: ?[A-Z0-9]{4}){2,7}(?: ?[A-Z0-9]{1,4})?\b/';

    /**
     * @param  'info'|'warn'|'error'  $level
     * @param  'fout'|'traag'|'taak'|'bewaking'  $source
     * @param  array<string, scalar|null>  $data
     */
    public function record(string $level, string $source, string $message, ?string $errorId = null, ?string $requestId = null, ?int $durationMs = null, array $data = []): void
    {
        try {
            AppLogEntry::query()->create([
                'logged_at' => CarbonImmutable::now(),
                'level' => $level,
                'source' => $source,
                'message' => self::clean($message, self::MAX_MESSAGE),
                'error_id' => $errorId,
                'request_id' => $requestId !== null && preg_match('/^[A-Za-z0-9._-]{1,40}$/', $requestId) === 1 ? $requestId : null,
                'duration_ms' => $durationMs,
                'data' => $data === [] ? null : self::cleanData($data),
            ]);
        } catch (Throwable $error) {
            Log::warning('[logboek] Regel niet vast te leggen.', ['fout' => MonitoringText::redact($error->getMessage(), 200)]);
        }
    }

    /** Reports an unhandled error: a short code in the file log (with the trace) and a Logboek line with the same code. */
    public static function reportError(mixed $error): void
    {
        if (! $error instanceof Throwable) {
            return;
        }
        $errorId = self::newErrorId();
        Log::error('[fout '.$errorId.'] '.self::describe($error), ['exception' => $error]);
        $request = request();
        app(self::class)->record('error', 'fout', self::describe($error), $errorId, $request->header('X-Request-Id'), data: ['pad' => LogRequests::normalize($request->path())]);
    }

    /** Text for an error line: a database error only gives its code, because its message holds the SQL with the filled-in values (personal data). */
    public static function describe(Throwable $error): string
    {
        $detail = $error instanceof QueryException ? 'databasefout (SQLSTATE '.$error->getCode().')' : $error->getMessage();

        return class_basename($error).': '.$detail;
    }

    /** A cleaned, shortened text without secrets, e-mail addresses or IBANs. */
    public static function clean(string $text, int $max = self::MAX_MESSAGE): string
    {
        $text = MonitoringText::redact($text, $max * 2);
        $text = (string) preg_replace([self::EMAIL, self::IBAN], ['***@***', 'IBAN-***'], $text);

        return mb_substr($text, 0, $max);
    }

    /**
     * @param  array<string, scalar|null>  $data
     * @return array<string, scalar|null>
     */
    private static function cleanData(array $data): array
    {
        $clean = [];
        foreach (array_slice($data, 0, 20, true) as $key => $value) {
            $clean[$key] = preg_match(self::SENSITIVE_KEY, $key) === 1 ? '***' : (is_string($value) ? self::clean($value, 300) : $value);
        }

        return $clean;
    }

    /** Short code to find one error back, also written to the file log. */
    public static function newErrorId(): string
    {
        return bin2hex(random_bytes(4));
    }
}
