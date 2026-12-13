<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Stock\Freight\FreightAllocation;
use App\Domains\Stock\Freight\FreightRules;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-type OwnRule array{mode: string, pct_bp: int|null, per_quantity: int|null, unit: string}
 * @phpstan-type ResolveCase array{input: array{default_pct_bp: int, levels: list<array{source: string, rule: OwnRule|null}>}, old: array{mode: string, pct_bp: int, per_quantity: int|null, unit: string, source: string, warning: string|null}}
 * @phpstan-type AllocateCase array{input: array{amount_cents: int, lines: list<array{id: string, quantity: int, unit_cost_cents: int|null, rule: array{mode: string, pct_bp: int, per_quantity: int|null, ldm: string|null}}>}, old: array{amounts: array<string, int>, basis: string}}
 *
 * Parity of the freight core with the old app (hub/backend/src/artikelen/freight.js). The golden file holds generated
 * cases with the outcome of the old resolveRule and allocate (scripts/omzetting/pariteit/vracht.mjs); the new
 * FreightRules::resolve and FreightAllocation::allocate must give the same rule and the same cents per line.
 */
final class VrachtTest extends TestCase
{
    private const array UNITS = [
        ['key' => 'trailer', 'label' => 'Trailer', 'ldm' => '13.6'],
        ['key' => 'container-40ft', 'label' => '40ft container', 'ldm' => '12'],
        ['key' => 'europallet', 'label' => 'Europallet', 'ldm' => '0.4'],
        ['key' => 'blokpallet', 'label' => 'Blokpallet', 'ldm' => '0.5'],
    ];

    /** @var array<mixed>|null */
    private static ?array $golden = null;

    /**
     * The golden cases of one family; the caller states their shape.
     *
     * @return array<mixed>
     */
    private static function cases(string $family): array
    {
        if (self::$golden === null) {
            $decoded = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/Pariteit/vracht.json'), true, 512, JSON_THROW_ON_ERROR);
            self::$golden = is_array($decoded) ? $decoded : [];
        }
        $cases = self::$golden[$family] ?? [];

        return is_array($cases) ? $cases : [];
    }

    public function test_the_rule_that_applies_is_the_same_as_in_the_old_app(): void
    {
        /** @var list<ResolveCase> $cases */
        $cases = self::cases('resolve');
        $this->assertCount(250, $cases);
        foreach ($cases as $index => $case) {
            $resolved = FreightRules::resolve($case['input']['levels'], ['default_pct_bp' => $case['input']['default_pct_bp'], 'units' => self::UNITS]);
            $this->assertSame($case['old'], [
                'mode' => $resolved['mode'],
                'pct_bp' => $resolved['pct_bp'],
                'per_quantity' => $resolved['per_quantity'],
                'unit' => $resolved['unit'],
                'source' => $resolved['source'],
                'warning' => $resolved['warning'],
            ], 'resolve case '.$index);
        }
    }

    public function test_the_freight_per_line_is_the_same_as_in_the_old_app(): void
    {
        /** @var list<AllocateCase> $cases */
        $cases = self::cases('allocate');
        $this->assertCount(250, $cases);
        foreach ($cases as $index => $case) {
            $result = FreightAllocation::allocate($case['input']['amount_cents'], $case['input']['lines']);
            $this->assertSame($case['old']['basis'], $result['basis'], 'allocate case '.$index);
            $this->assertSame($case['old']['amounts'], $result['amounts'], 'allocate case '.$index);
        }
    }
}
