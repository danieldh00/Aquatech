<?php

namespace Tests\Unit\Pariteit;

use App\Domains\WorkOrders\WorkOrderBook;
use App\Domains\WorkOrders\WorkOrderData;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-type QuoteLine array{section: string, code: string|null, description: string, quantity_hundredths: int, unit: string|null, optional: bool, selected: bool}
 * @phpstan-type WorkOrderCase array{input: array{lines: list<QuoteLine>, done: list<bool>, actual_hours: list<float|int>, picked: list<bool>}, old: array{steps: list<array{phase: string, title: string, hours_hundredths: int}>, materials: list<array{code: string, description: string, quantity_hundredths: int, unit: string}>, progress: array<string, int>}}
 *
 * Parity of the work order core with the old app (hub/frontend/werkorders/workorder-core.js). The golden file holds
 * generated quotes with the steps, materials and progress of the old fromQuote/progress
 * (scripts/omzetting/pariteit/werkorder.mjs). Same order of steps on the site, same phases, titles, hours, materials
 * and progress. Accepted difference: the ids of steps and materials (old: one counter for both, new: one per list);
 * they are internal and never shown.
 */
final class WerkorderTest extends TestCase
{
    public function test_steps_materials_and_progress_are_the_same_as_in_the_old_app(): void
    {
        $decoded = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/Pariteit/werkorder.json'), true, 512, JSON_THROW_ON_ERROR);
        /** @var list<WorkOrderCase> $cases */
        $cases = is_array($decoded) && is_array($decoded['cases'] ?? null) ? $decoded['cases'] : [];
        $this->assertCount(200, $cases);
        foreach ($cases as $index => $case) {
            // An option the customer did not choose is not part of the work (QuoteLine::counts in the quote source).
            $lines = [];
            foreach ($case['input']['lines'] as $line) {
                if (! $line['optional'] || $line['selected']) {
                    $lines[] = ['section' => $line['section'], 'article_id' => null, 'code' => $line['code'], 'description' => $line['description'], 'quantity_hundredths' => $line['quantity_hundredths'], 'unit' => $line['unit']];
                }
            }
            $data = WorkOrderData::clean(['steps' => WorkOrderBook::stepsFromQuote($lines), 'materials' => WorkOrderBook::materialsFromQuote($lines)]);

            $this->assertSame($case['old']['steps'], array_map(static fn (array $step): array => ['phase' => $step['phase'], 'title' => $step['title'], 'hours_hundredths' => (int) round($step['hours'] * 100)], $data['steps']), 'steps case '.$index);
            $this->assertSame($case['old']['materials'], array_map(static fn (array $material): array => ['code' => $material['code'], 'description' => $material['description'], 'quantity_hundredths' => $material['quantity_hundredths'], 'unit' => $material['unit']], $data['materials']), 'materials case '.$index);

            foreach ($data['steps'] as $position => $step) {
                $data['steps'][$position] = [...$step, 'done' => $case['input']['done'][$position], 'actual_hours' => (float) $case['input']['actual_hours'][$position]];
            }
            foreach ($data['materials'] as $position => $material) {
                $data['materials'][$position] = [...$material, 'picked' => $case['input']['picked'][$position]];
            }
            $progress = WorkOrderData::progress($data);
            $this->assertSame($case['old']['progress'], [
                'steps' => $progress['steps'], 'done' => $progress['done'], 'pct' => $progress['pct'],
                'hours_hundredths' => (int) round($progress['hours'] * 100), 'actual_hours_hundredths' => (int) round($progress['actual_hours'] * 100),
                'materials' => $progress['materials'], 'picked' => $progress['picked'],
            ], 'progress case '.$index);
        }
    }
}
