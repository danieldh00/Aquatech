<?php

namespace App\Domains\News;

use App\Support\Legacy\LegacySchema;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Copies the messages of the old page Nieuws and every user's last visit ("newsSeenAt", "seenRelease") into the new tables
 * (ADR 0012, step 4 of docs/OMZETTING.md). Idempotent: messages keep their old uuid, so a second run updates
 * instead of duplicating. Authors and visits are matched to new accounts by e-mail address; an author without
 * a new account keeps only the name. A dry run counts without writing.
 */
final class NewsImport
{
    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * @return array{messages: int, new: int, updated: int, shortened: int, without_author: int, visits: int}
     */
    public function run(LegacySchema $legacy, string $legacyTenantId, bool $dryRun): array
    {
        $counts = ['messages' => 0, 'new' => 0, 'updated' => 0, 'shortened' => 0, 'without_author' => 0, 'visits' => 0];
        if (! $legacy->has('news')) {
            return $counts;
        }

        $tenantId = $this->tenancy->id();
        $accounts = $this->accountsByEmail($tenantId);
        $legacyUsers = $legacy->has('users') ? $this->legacyUsers($legacy, $legacyTenantId) : [];
        $existing = array_flip(DB::table('news')->where('tenant_id', $tenantId)->pluck('id')->map(fn (mixed $id): string => self::text($id))->all());

        $rows = [];
        $messages = $legacy->table('news')
            ->where('tenant_id', $legacyTenantId)
            ->orderBy('created_at')
            ->get(['id', 'title', 'body', 'audience', 'pinned', 'author_id', 'author_name', 'created_at', 'updated_at']);
        foreach ($messages as $old) {
            $id = self::text($old->id);
            $title = self::limit(self::text($old->title), 120);
            $body = self::limit(self::text($old->body), 4000);
            if ($title !== self::text($old->title) || $body !== self::text($old->body)) {
                $counts['shortened']++;
            }
            $email = $legacyUsers[self::text($old->author_id)]['email'] ?? null;
            $authorId = $email === null ? null : ($accounts[$email] ?? null);
            if ($authorId === null) {
                $counts['without_author']++;
            }
            $counts[isset($existing[$id]) ? 'updated' : 'new']++;
            $authorName = trim(self::text($old->author_name));
            $rows[] = [
                'id' => $id,
                'tenant_id' => $tenantId,
                'title' => $title,
                'body' => $body,
                'audience' => self::text($old->audience) === 'iedereen' ? 'iedereen' : 'medewerkers',
                'pinned' => self::text($old->pinned) === '1',
                'author_id' => $authorId,
                'author_name' => self::limit($authorName !== '' ? $authorName : 'Onbekend', 255),
                'published_at' => self::text($old->created_at),
                'created_at' => self::text($old->created_at),
                'updated_at' => self::text($old->updated_at),
            ];
        }
        $counts['messages'] = count($rows);

        $visits = $this->visits($legacyUsers, $accounts);
        $counts['visits'] = count($visits);
        if ($dryRun) {
            return $counts;
        }

        DB::transaction(function () use ($rows, $visits, $tenantId): void {
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('news')->upsert(
                    $chunk,
                    ['id'],
                    ['title', 'body', 'audience', 'pinned', 'author_id', 'author_name', 'published_at', 'updated_at'],
                );
            }
            foreach ($visits as $userId => $visit) {
                // Never move a visit back: a newer visit in the new app wins (it also holds the newer seen version).
                DB::statement(
                    'insert into news_reads (id, tenant_id, user_id, seen_at, seen_release, created_at, updated_at) values (?, ?, ?, ?, ?, now(), now())
                     on conflict (tenant_id, user_id) do update set seen_at = greatest(news_reads.seen_at, excluded.seen_at),
                       seen_release = coalesce(news_reads.seen_release, excluded.seen_release), updated_at = now()',
                    [(string) Str::uuid7(), $tenantId, $userId, $visit['at'], $visit['release']],
                );
            }
        });

        return $counts;
    }

    /**
     * @return array<string, string> lower-case e-mail => new user id
     */
    private function accountsByEmail(string $tenantId): array
    {
        $accounts = [];
        foreach (DB::table('users')->where('tenant_id', $tenantId)->get(['id', 'email']) as $user) {
            $accounts[Str::lower(self::text($user->email))] = self::text($user->id);
        }

        return $accounts;
    }

    /**
     * Old accounts with an e-mail address, with their preferences (JSON text).
     *
     * @return array<string, array{email: string, preferences: string}> old user id => fields
     */
    private function legacyUsers(LegacySchema $legacy, string $legacyTenantId): array
    {
        $users = [];
        $rows = $legacy->table('users')
            ->where('tenant_id', $legacyTenantId)
            ->whereNotNull('email')
            ->where('email', '<>', '')
            ->get(['id', 'email', 'preferences']);
        foreach ($rows as $user) {
            $users[self::text($user->id)] = ['email' => Str::lower(trim(self::text($user->email))), 'preferences' => self::text($user->preferences)];
        }

        return $users;
    }

    /**
     * Last visit of Nieuws per new account, from the old preferences `newsSeenAt` and `seenRelease`.
     *
     * @param  array<string, array{email: string, preferences: string}>  $legacyUsers
     * @param  array<string, string>  $accounts
     * @return array<string, array{at: string, release: string|null}> new user id => ISO time and the newest version seen
     */
    private function visits(array $legacyUsers, array $accounts): array
    {
        $visits = [];
        foreach ($legacyUsers as $user) {
            $userId = $accounts[$user['email']] ?? null;
            $preferences = json_decode($user['preferences'], true);
            $seen = is_array($preferences) ? ($preferences['newsSeenAt'] ?? null) : null;
            if ($userId === null || ! is_string($seen) || $seen === '') {
                continue;
            }
            $release = $preferences['seenRelease'] ?? null;
            try {
                $visits[$userId] = [
                    'at' => CarbonImmutable::parse($seen)->utc()->toIso8601ZuluString(),
                    'release' => is_string($release) && preg_match('/^\d{1,4}\.\d{1,4}\.\d{1,4}$/', $release) === 1 ? $release : null,
                ];
            } catch (Throwable) {
                continue;
            }
        }

        return $visits;
    }

    /** A column value as text; null and non-scalar values become an empty string. */
    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function limit(string $text, int $max): string
    {
        return mb_strlen($text) <= $max ? $text : rtrim(mb_substr($text, 0, $max - 1)).'…';
    }
}
