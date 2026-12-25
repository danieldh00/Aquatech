<?php

namespace App\Domains\Settings;

/**
 * The AI models a beheerder can choose (Beheer > Koppelingen > AI-sleutel), with the prices of Anthropic per million tokens in
 * dollars. A price change: adjust the amounts here; requests already logged keep the cost they were logged with.
 */
final class AiModels
{
    public const string DEFAULT = 'claude-opus-5-6';

    public const string LIGHT = 'claude-sonnet-5-6';

    /** Model id => label. A model that was selectable stays here, so an organisation's own choice keeps working. */
    public const array SELECTABLE = [
        'claude-opus-5-6' => 'Claude Opus 5.6',
        'claude-sonnet-5-6' => 'Claude Sonnet 5.6',
        'claude-fable-5-2' => 'Claude Fable 5.2',
        'claude-opus-5-5' => 'Claude Opus 5.5',
        'claude-sonnet-5-5' => 'Claude Sonnet 5.5',
        'claude-haiku-5-5' => 'Claude Haiku 5.5',
        'claude-fable-5-1' => 'Claude Fable 5.1',
    ];

    /**
     * Dollars per million tokens: input, output, cache read, cache write. Models that only appear as the answer of a
     * server-side fallback are listed too.
     */
    public const array PRICES = [
        'claude-opus-5-6' => ['input' => 4.0, 'output' => 20.0, 'cache_read' => 0.2, 'cache_write' => 5.0],
        'claude-sonnet-5-6' => ['input' => 2.0, 'output' => 10.0, 'cache_read' => 0.1, 'cache_write' => 2.5],
        'claude-opus-5-5' => ['input' => 4.0, 'output' => 20.0, 'cache_read' => 0.2, 'cache_write' => 5.0],
        'claude-sonnet-5-5' => ['input' => 2.0, 'output' => 10.0, 'cache_read' => 0.1, 'cache_write' => 2.5],
        'claude-haiku-5-5' => ['input' => 0.1, 'output' => 0.5, 'cache_read' => 0.01, 'cache_write' => 0.125],
        'claude-fable-5-2' => ['input' => 8.0, 'output' => 40.0, 'cache_read' => 0.2, 'cache_write' => 10.0],
        'claude-fable-5-1' => ['input' => 10.0, 'output' => 50.0, 'cache_read' => 0.25, 'cache_write' => 12.5],
        'claude-opus-5' => ['input' => 5.0, 'output' => 25.0, 'cache_read' => 0.5, 'cache_write' => 6.25],
        'claude-opus-4-8' => ['input' => 5.0, 'output' => 25.0, 'cache_read' => 0.5, 'cache_write' => 6.25],
        'claude-sonnet-5' => ['input' => 2.0, 'output' => 10.0, 'cache_read' => 0.2, 'cache_write' => 2.5],
        'claude-fable-5' => ['input' => 10.0, 'output' => 50.0, 'cache_read' => 1.0, 'cache_write' => 12.5],
    ];

    /** Models with a higher price per token for a long prompt: above this many prompt tokens every price counts this many times. */
    private const array LONG_PROMPT = [
        'claude-haiku-5-5' => ['above' => 100_000, 'times' => 5],
    ];

    /** Cost in micro-dollars; an unknown model is priced like the default model. */
    public static function costUsdMicro(string $model, int $input, int $output, int $cacheRead = 0, int $cacheWrite = 0): int
    {
        $price = self::PRICES[$model] ?? self::PRICES[self::DEFAULT];

        $long = self::LONG_PROMPT[$model] ?? null;
        $times = $long !== null && $input + $cacheRead + $cacheWrite > $long['above'] ? $long['times'] : 1;

        // Dollars per million tokens equals micro-dollars per token.
        return (int) round($times * ($input * $price['input'] + $output * $price['output'] + $cacheRead * $price['cache_read'] + $cacheWrite * $price['cache_write']));
    }
}
