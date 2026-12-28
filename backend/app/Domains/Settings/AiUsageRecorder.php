<?php

namespace App\Domains\Settings;

use App\Domains\Logboek\AppLog;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Logs one AI request with its cost at today's prices and the exchange rate of the settings (aiEurCentsPerUsd). A failing log never fails the AI function: the request is paid and its result is ready. */
final class AiUsageRecorder
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  array{input?: int, output?: int, cache_read?: int, cache_write?: int}  $usage  tokens as the service reports them
     */
    public function record(string $feature, string $model, array $usage, ?string $userId): void
    {
        try {
            $this->write($feature, $model, $usage, $userId);
        } catch (Throwable $error) {
            Log::warning('AI-kosten niet vastgelegd', ['feature' => $feature, 'error' => AppLog::describe($error)]);
        }
    }

    /** Removes usage lines older than the retention of the audit log (auditRetentionDays, as in the old app). */
    public function prune(): int
    {
        /** @var int $removed */
        $removed = AiUsage::query()->where('created_at', '<', now()->subDays($this->settings->int('auditRetentionDays')))->delete();

        return $removed;
    }

    /**
     * @param  array{input?: int, output?: int, cache_read?: int, cache_write?: int}  $usage
     */
    private function write(string $feature, string $model, array $usage, ?string $userId): void
    {
        $input = $usage['input'] ?? 0;
        $output = $usage['output'] ?? 0;
        $cacheRead = $usage['cache_read'] ?? 0;
        $cacheWrite = $usage['cache_write'] ?? 0;
        $usd = AiModels::costUsdMicro($model, $input, $output, $cacheRead, $cacheWrite);
        AiUsage::query()->create([
            'user_id' => $userId,
            'feature' => $feature,
            'model' => $model,
            'input_tokens' => $input,
            'output_tokens' => $output,
            'cache_read_tokens' => $cacheRead,
            'cache_write_tokens' => $cacheWrite,
            'cost_usd_micro' => $usd,
            'cost_eur_micro' => (int) round($usd * $this->settings->int('aiEurCentsPerUsd') / 100),
            'created_at' => now(),
        ]);
    }

    /**
     * The tokens of a response of the service (its `usage` object), whatever is missing as 0.
     *
     * @return array{input: int, output: int, cache_read: int, cache_write: int}
     */
    public static function tokensOf(mixed $usage): array
    {
        $count = static fn (string $key): int => is_array($usage) && is_numeric($usage[$key] ?? null) ? max(0, (int) $usage[$key]) : 0;

        return [
            'input' => $count('input_tokens'),
            'output' => $count('output_tokens'),
            'cache_read' => $count('cache_read_input_tokens'),
            'cache_write' => $count('cache_creation_input_tokens'),
        ];
    }
}
