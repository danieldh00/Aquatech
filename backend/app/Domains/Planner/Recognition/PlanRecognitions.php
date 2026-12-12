<?php

namespace App\Domains\Planner\Recognition;

use App\Domains\Planner\Plan;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Stored AI recognitions and learned colours (ADR 0078, as recognitions.js of the old application).
 * - findAi/saveAi: the same drawing with the same model and instruction gives the stored answer, without cost.
 * - addSamples: the colour counts after an AI recognition, once, only by the user who asked for it (old audit B-18).
 * - savePlanSamples: the counts of an approved plan; one row per plan.
 * - learned: the counts of the latest examples added up (an approved plan counts twice), 60 seconds in the cache.
 */
final class PlanRecognitions
{
    /** Version of the colour boxes (FEATURE_VERSION in localrecog.js). */
    public const int FEATURE_VERSION = 1;

    /** 8 × 8 × 8 colour boxes × 3 textures (featureKey in localrecog.js). */
    private const int FEATURE_BINS = 8 * 8 * 8 * 3;

    /** This many recent examples count. */
    private const int MAX_EXAMPLES = 300;

    /** One drawing is at most 1000 × 1000 pixels in the recognition (WORK_MAX), so never more samples. */
    private const int MAX_TOTAL = 1_000_000;

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * The newest AI recognition of this drawing with this model and instruction.
     *
     * @return array{id: string, result: array<string, mixed>, learned: bool}|null
     */
    public function findAi(string $hash, string $model, string $version): ?array
    {
        $row = PlanRecognition::query()->select(['id', 'result', 'samples'])
            ->where('source', 'ai')->where('image_hash', $hash)->where('model', $model)->where('version', $version)
            ->orderByDesc('created_at')->first();
        if ($row === null || ! is_array($row->result)) {
            return null;
        }

        return ['id' => $row->id, 'result' => $row->result, 'learned' => $row->samples !== null];
    }

    /**
     * @param  array<string, mixed>  $result
     */
    public function saveAi(?string $userId, string $hash, string $model, string $version, array $result): string
    {
        $row = new PlanRecognition;
        $row->forceFill(['user_id' => $userId, 'source' => 'ai', 'image_hash' => $hash, 'model' => $model, 'version' => $version, 'result' => $result])->save();

        return $row->id;
    }

    /**
     * Stores the counts of an AI recognition: only the first time and only by the user who asked for it.
     *
     * @param  array{v: int, bins: array<int, list<int>>}  $samples
     */
    public function addSamples(string $recognitionId, array $samples, string $userId): bool
    {
        $changed = PlanRecognition::query()->whereKey($recognitionId)->where('source', 'ai')->whereNull('samples')
            ->where('user_id', $userId)->update(['samples' => json_encode($samples), 'updated_at' => now()]);
        if ($changed > 0) {
            $this->forgetLearned();
        }

        return $changed > 0;
    }

    /**
     * The counts of an approved plan; a new approval replaces the old counts.
     *
     * @param  array{v: int, bins: array<int, list<int>>}  $samples
     */
    public function savePlanSamples(string $planId, array $samples, string $userId): void
    {
        DB::transaction(function () use ($planId, $samples, $userId): void {
            // The plan row exists (approved): locking it lets two approvals at once update one row instead of both inserting.
            Plan::query()->select(['id'])->whereKey($planId)->lockForUpdate()->first();
            $row = PlanRecognition::query()->select(['id'])->where('source', 'plan')->where('plan_id', $planId)->lockForUpdate()->first() ?? new PlanRecognition;
            $row->forceFill(['source' => 'plan', 'plan_id' => $planId, 'user_id' => $userId, 'samples' => $samples])->save();
        });
        $this->forgetLearned();
    }

    /**
     * What the organisation learned: per colour box the counts per area type.
     *
     * @return array{v: int, examples: int, bins: array<int, list<int>>}
     */
    public function learned(): array
    {
        /** @var array{v: int, examples: int, bins: array<int, list<int>>} */
        return Cache::remember($this->learnedKey(), 60, function (): array {
            $rows = PlanRecognition::query()->select(['source', 'samples'])->whereNotNull('samples')
                ->orderByDesc('created_at')->limit(self::MAX_EXAMPLES)->get();
            $bins = [];
            $examples = 0;
            foreach ($rows as $row) {
                $samples = $row->samples;
                if (! is_array($samples) || ($samples['v'] ?? null) !== self::FEATURE_VERSION || ! is_array($samples['bins'] ?? null)) {
                    continue;
                }
                $weight = $row->source === 'plan' ? 2 : 1;
                foreach ($samples['bins'] as $bin => $counts) {
                    $total = $bins[(int) $bin] ?? [0, 0, 0, 0, 0, 0];
                    for ($type = 0; $type < 6; $type++) {
                        $total[$type] += (is_array($counts) && is_int($counts[$type] ?? null) ? $counts[$type] : 0) * $weight;
                    }
                    $bins[(int) $bin] = $total;
                }
                $examples++;
            }

            return ['v' => self::FEATURE_VERSION, 'examples' => $examples, 'bins' => $bins];
        });
    }

    /**
     * Checks the counts from the browser: `{ v, bins: { box: [6 whole numbers] } }`. Null when invalid or empty.
     *
     * @return array{v: int, bins: array<int, list<int>>}|null
     */
    public static function sanitizeSamples(mixed $raw): ?array
    {
        if (! is_array($raw) || ($raw['v'] ?? null) !== self::FEATURE_VERSION || ! is_array($raw['bins'] ?? null)) {
            return null;
        }
        $bins = [];
        $total = 0;
        foreach ($raw['bins'] as $key => $counts) {
            $bin = filter_var($key, FILTER_VALIDATE_INT);
            if ($bin === false || $bin < 0 || $bin >= self::FEATURE_BINS || ! is_array($counts) || count($counts) !== 6) {
                return null;
            }
            $rounded = [];
            foreach (array_values($counts) as $count) {
                if (! is_int($count) && ! is_float($count)) {
                    return null;
                }
                $value = (int) round($count);
                if ($value < 0 || $value > self::MAX_TOTAL) {
                    return null;
                }
                $rounded[] = $value;
            }
            $total += array_sum($rounded);
            if ($total > self::MAX_TOTAL) {
                return null;
            }
            if (array_sum($rounded) > 0) {
                $bins[$bin] = $rounded;
            }
        }

        return $bins === [] ? null : ['v' => self::FEATURE_VERSION, 'bins' => $bins];
    }

    private function learnedKey(): string
    {
        return 'planner:learned:'.$this->tenancy->id();
    }

    private function forgetLearned(): void
    {
        Cache::forget($this->learnedKey());
    }
}
