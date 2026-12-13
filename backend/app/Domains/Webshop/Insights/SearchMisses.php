<?php

namespace App\Domains\Webshop\Insights;

use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Search terms in the shop that found nothing, counted per organisation and normalised term, so the beheerder sees what
 * visitors look for and do not find. Only the term is stored, never who searched; a term that looks like personal data
 * (an e-mail address, a long number) is skipped, at most 500 terms are kept, and a term not searched for 90 days is wiped.
 */
final class SearchMisses
{
    public const int MAX_TERMS = 500;

    public const int MAX_AGE_DAYS = 90;

    private const int MAX_LENGTH = 40;

    /** Lower case, no accents, letters and digits separated by single spaces. */
    public static function normalize(string $query): string
    {
        $ascii = Str::lower(Str::ascii($query));

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $ascii));
    }

    /**
     * Counts a search without a result.
     *
     * @return bool false when the term may not be stored
     */
    public function record(string $query): bool
    {
        $term = self::normalize($query);
        if (strlen($term) < 2 || strlen($term) > self::MAX_LENGTH || str_contains($query, '@') || preg_match('/\d{8,}/', str_replace(' ', '', $term)) === 1) {
            return false;
        }
        $tenant = app(Tenancy::class)->id();
        $now = CarbonImmutable::now();

        DB::transaction(function () use ($tenant, $term, $now): void {
            $known = DB::table('shop_search_misses')->where('tenant_id', $tenant)->where('term', $term)->exists();
            if (! $known && DB::table('shop_search_misses')->where('tenant_id', $tenant)->count() >= self::MAX_TERMS) {
                $oldest = DB::table('shop_search_misses')->where('tenant_id', $tenant)->orderBy('hits')->orderBy('last_at')->value('id');
                DB::table('shop_search_misses')->where('id', $oldest)->delete();
            }
            DB::statement(
                'INSERT INTO shop_search_misses (id, tenant_id, term, hits, first_at, last_at) VALUES (?, ?, ?, 1, ?, ?) '
                .'ON CONFLICT (tenant_id, term) DO UPDATE SET hits = shop_search_misses.hits + 1, last_at = EXCLUDED.last_at',
                [(string) Str::uuid7(), $tenant, $term, $now, $now],
            );
        });

        return true;
    }

    /**
     * The terms, the most searched first.
     *
     * @return list<array{term: string, hits: int, first_at: string, last_at: string}>
     */
    public function list(): array
    {
        $rows = DB::table('shop_search_misses')->where('tenant_id', app(Tenancy::class)->id())
            ->orderByDesc('hits')->orderByDesc('last_at')->limit(self::MAX_TERMS)->get(['term', 'hits', 'first_at', 'last_at']);

        return $rows->map(static fn (object $row): array => [
            'term' => $row->term,
            'hits' => (int) $row->hits,
            'first_at' => CarbonImmutable::parse($row->first_at)->toIso8601String(),
            'last_at' => CarbonImmutable::parse($row->last_at)->toIso8601String(),
        ])->all();
    }

    /** Wipes the terms nobody searched for in 90 days, in every organisation. */
    public function prune(): int
    {
        return DB::table('shop_search_misses')->where('last_at', '<', CarbonImmutable::now()->subDays(self::MAX_AGE_DAYS))->delete();
    }
}
