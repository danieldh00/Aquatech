<?php

namespace App\Domains\Invoices\Visma;

use App\Domains\Logboek\AppLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The log of the Visma connection (ADR 0051, as hub/backend/src/verkoop/visma-log.js): what went to Visma or was read
 * from it, by whom or what and with which outcome. Only short readable messages, never tokens or full answers.
 * A failure that repeats (same kind, reference and message) raises the counter of the first line; a successful read
 * of the options within 30 minutes is not logged again. Writing the log never stops the work.
 */
final class VismaLogbook
{
    public const array KINDS = ['verbonden', 'verbroken', 'klant', 'factuur', 'opties', 'aanmelding', 'instelling'];

    private const int READ_DEDUPE_MINUTES = 30;

    public const int PAGE = 50;

    /**
     * @param  array{source?: string, actor?: string}  $origin
     */
    public function record(string $kind, bool $ok, string $message, string $direction = '', string $reference = '', array $origin = []): void
    {
        try {
            $this->write($kind, $ok, $message, $direction, $reference, $origin);
        } catch (\Throwable $error) {
            Log::warning('Visma: writing the log failed: '.AppLog::describe($error));
        }
    }

    /**
     * Newest first, with a cursor (`<time>|<id>`) for the next page.
     *
     * @return array{items: list<array{id: string, at: string, last_at: string, kind: string, direction: string, ok: bool, source: string, actor: string, reference: string, message: string, count: int}>, next: string|null}
     */
    public function page(?string $before, bool $onlyErrors, int $limit = self::PAGE): array
    {
        $query = VismaLogEntry::query()->select(VismaLogEntry::COLUMNS)->orderByDesc('created_at')->orderByDesc('id')->limit($limit + 1);
        if ($onlyErrors) {
            $query->where('ok', false);
        }
        [$time, $id] = array_pad(explode('|', (string) $before, 2), 2, '');
        if ($id !== '' && preg_match('/^[0-9a-f-]{36}$/', $id) === 1) {
            try {
                $at = CarbonImmutable::parse($time);
                $query->where(fn ($where) => $where->where('created_at', '<', $at)->orWhere(fn ($same) => $same->where('created_at', $at)->where('id', '<', $id)));
            } catch (\Throwable) {
                // An unreadable cursor starts at the top.
            }
        }
        $rows = $query->get();
        $more = $rows->count() > $limit;
        $page = $rows->take($limit);
        $items = array_values($page->map(static fn (VismaLogEntry $row): array => [
            'id' => $row->id, 'at' => $row->created_at->toIso8601String(), 'last_at' => $row->last_at->toIso8601String(), 'kind' => $row->kind,
            'direction' => $row->direction, 'ok' => $row->ok, 'source' => $row->source, 'actor' => $row->actor, 'reference' => $row->reference,
            'message' => $row->message, 'count' => $row->repeat_count,
        ])->all());
        $last = $page->last();

        return ['items' => $items, 'next' => $more && $last !== null ? $last->created_at->format('Y-m-d\TH:i:s.uP').'|'.$last->id : null];
    }

    /** Removes lines older than the retention of the audit log. */
    public function prune(int $days): int
    {
        $deleted = VismaLogEntry::query()->where('last_at', '<', CarbonImmutable::now()->subDays($days))->delete();

        return is_int($deleted) ? $deleted : 0;
    }

    /**
     * @param  array{source?: string, actor?: string}  $origin
     */
    private function write(string $kind, bool $ok, string $message, string $direction, string $reference, array $origin): void
    {
        $entry = [
            'direction' => in_array($direction, ['naar', 'van'], true) ? $direction : '',
            'ok' => $ok,
            'source' => ($origin['source'] ?? '') === 'handmatig' ? 'handmatig' : 'automatisch',
            'actor' => self::shorten($origin['actor'] ?? '', 120),
            'reference' => self::shorten($reference, 80),
            'message' => self::shorten($message, 300),
        ];
        $now = CarbonImmutable::now();
        $last = VismaLogEntry::query()->select(['id', 'ok', 'message', 'created_at'])->where('kind', $kind)->where('reference', $entry['reference'])
            ->orderByDesc('created_at')->orderByDesc('id')->first();
        if ($last !== null && ! $ok && ! $last->ok && $last->message === $entry['message']) {
            VismaLogEntry::query()->whereKey($last->id)->update(['last_at' => $now, 'repeat_count' => DB::raw('repeat_count + 1')]);

            return;
        }
        if ($kind === 'opties' && $ok && $last !== null && $last->ok && $last->created_at->greaterThan($now->subMinutes(self::READ_DEDUPE_MINUTES))) {
            return;
        }
        VismaLogEntry::query()->create([...$entry, 'kind' => $kind, 'created_at' => $now, 'last_at' => $now, 'repeat_count' => 1]);
    }

    private static function shorten(string $value, int $length): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/', ' ', $value)), 0, $length);
    }
}
