<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpCall;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Limits per user for the tools (same numbers as the old application): a leaked token must not be able to walk the whole
 * customer list or flood the app.
 */
final class ToolLimits
{
    /** @var array<string, array{max: int, seconds: int}> */
    private const array BUCKETS = [
        'zoeken' => ['max' => 120, 'seconds' => 3600],
        'lezen' => ['max' => 300, 'seconds' => 3600],
        'klant' => ['max' => 30, 'seconds' => 3600],
        'debiteuren' => ['max' => 60, 'seconds' => 3600],
        'rapport' => ['max' => 20, 'seconds' => 3600],
        'offerte' => ['max' => 30, 'seconds' => 3600],
        'offerte-dag' => ['max' => 150, 'seconds' => 86400],
        'plan' => ['max' => self::PLANS_PER_HOUR, 'seconds' => 3600],
        'werkorder' => ['max' => 20, 'seconds' => 3600],
        'werkorder-dag' => ['max' => 100, 'seconds' => 86400],
        'boeken' => ['max' => 60, 'seconds' => 3600],
    ];

    /** Plans built per user per hour (plan_maken). */
    public const int PLANS_PER_HOUR = 10;

    /** The message when the read functions reach their limit. */
    public const string READS_LIMITED = 'Te veel opvragingen dit uur via de AI-koppeling. Probeer het later opnieuw of kijk in AquaTech.';

    /** Counts one use; false when the limit of this bucket is reached. */
    public static function allow(string $bucket, McpCall $call): bool
    {
        $limit = self::BUCKETS[$bucket];

        return RateLimiter::attempt("mcp-{$bucket}:{$call->user->id}", $limit['max'], static fn (): bool => true, $limit['seconds']) !== false;
    }
}
