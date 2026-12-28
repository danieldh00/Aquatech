<?php

namespace App\Domains\Planner;

use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The own sprinkler library of the organisation (Beheer > Sproeiers): own bodies and nozzles on top of the standard of
 * the planner core. Uploading replaces all own rows in one transaction; the planner core checks every row again
 * (the browser is not trusted) and only rows that differ from the standard are kept.
 */
final class SprinklerLibrary
{
    public function __construct(private readonly PlanKernel $kernel, private readonly Tenancy $tenancy) {}

    /**
     * @return array{own: array{bodies: list<mixed>, nozzles: list<mixed>}|null, updatedAt: string|null}
     */
    public function get(): array
    {
        $own = ['bodies' => [], 'nozzles' => []];
        $updatedAt = null;
        foreach (SprinklerEntry::query()->select(['kind', 'data', 'updated_at'])->orderBy('kind')->orderBy('key')->get() as $entry) {
            $own[$entry->kind === 'body' ? 'bodies' : 'nozzles'][] = $entry->data;
            $moment = $entry->getAttribute('updated_at');
            if ($moment instanceof \DateTimeInterface && ($updatedAt === null || $moment->format(DATE_ATOM) > $updatedAt)) {
                $updatedAt = $moment->format(DATE_ATOM);
            }
        }

        return ['own' => $own['bodies'] === [] && $own['nozzles'] === [] ? null : $own, 'updatedAt' => $updatedAt];
    }

    /**
     * Replaces the own rows with an uploaded library.
     *
     * @return array{error?: string, counts?: array<string, int>, problems?: list<string>}
     */
    public function replace(mixed $raw, string $userId): array
    {
        $checked = $this->kernel->sanitizeLibrary($raw);
        $own = $checked['own'] ?? null;
        $problems = array_values(array_filter(is_array($checked['problems'] ?? null) ? $checked['problems'] : [], 'is_string'));
        if (! is_array($own)) {
            return ['error' => $problems[0] ?? 'De bibliotheek kon niet gecontroleerd worden.'];
        }
        $counts = $checked['counts'] ?? null;
        if (! is_array($counts) || ! is_int($counts['bodies'] ?? null) || ! is_int($counts['nozzles'] ?? null) || ! is_int($counts['own'] ?? null)) {
            return ['error' => 'De bibliotheek kon niet gecontroleerd worden.'];
        }
        $counts = ['bodies' => $counts['bodies'], 'nozzles' => $counts['nozzles'], 'own' => $counts['own']];
        if ($counts['bodies'] === 0 && $counts['nozzles'] === 0) {
            return ['error' => $problems === [] ? 'Het bestand bevat geen behuizingen of nozzles.'
                : 'Geen bruikbare regels gevonden. '.implode(' ', array_slice($problems, 0, 3))];
        }
        // One upload at a time per organisation: two at once would trip over the unique key of each other's rows.
        $lock = Cache::lock('planner:library:'.$this->tenancy->id(), 30);
        if (! $lock->get()) {
            return ['error' => 'Er wordt al een sproeierbibliotheek ingelezen. Probeer het zo opnieuw.'];
        }
        try {
            $this->store($own, $userId);
        } finally {
            $lock->release();
        }
        $this->forget();

        return ['counts' => $counts, 'problems' => array_slice($problems, 0, 50)];
    }

    /**
     * Writes the own rows in one transaction (all or nothing).
     *
     * @param  array<mixed>  $own
     */
    private function store(array $own, string $userId): void
    {
        DB::transaction(function () use ($own, $userId): void {
            SprinklerEntry::query()->delete();
            foreach (['body' => $own['bodies'] ?? [], 'nozzle' => $own['nozzles'] ?? []] as $kind => $list) {
                foreach (is_array($list) ? $list : [] as $entry) {
                    if (! is_array($entry) || ! is_string($entry['key'] ?? null)) {
                        continue;
                    }
                    $row = new SprinklerEntry;
                    $row->forceFill(['kind' => $kind, 'key' => mb_substr($entry['key'], 0, 120), 'data' => $entry, 'updated_by' => $userId])->save();
                }
            }
        });
    }

    /** Back to the standard library: removes every own row. Returns how many rows went. */
    public function reset(): int
    {
        $removed = SprinklerEntry::query()->delete();
        $this->forget();

        return is_int($removed) ? $removed : 0;
    }

    /** The planner data of this organisation is cached for a moment: a new library counts right away. */
    private function forget(): void
    {
        Cache::forget(PlannerData::CACHE_KEY.$this->tenancy->id());
    }
}
