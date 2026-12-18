<?php

namespace Tests\Feature\Domains\Settings;

use App\Domains\Settings\Legacy\LegacySettingsMap;
use App\Domains\Settings\ModuleRegistry;
use App\Domains\Settings\SettingsRegistry;
use Tests\TestCase;

/**
 * Every setting of the old app had a line in LegacySettingsMap (ADR 0085), so no setting was left behind silently at the
 * switch-over. The comparison with the old app's own list went with the old app (Melding: TAK-0201); the map stays.
 */
final class LegacySettingsMapTest extends TestCase
{
    public function test_every_line_has_a_known_status_and_a_reason(): void
    {
        $statuses = [LegacySettingsMap::TAKEN_OVER, LegacySettingsMap::ELSEWHERE, LegacySettingsMap::PARKED, LegacySettingsMap::NOT_USED];
        foreach (LegacySettingsMap::MAP as $key => $entry) {
            $this->assertContains($entry['status'], $statuses, $key);
            $this->assertNotSame('', trim($entry['note']), $key);
        }
    }

    public function test_nothing_is_parked_any_more(): void
    {
        // Every old setting has a place in the new stack (ADR 0085); a new parked key must be taken over before it merges.
        $statuses = array_count_values(array_column(LegacySettingsMap::MAP, 'status'));
        $this->assertArrayNotHasKey(LegacySettingsMap::PARKED, $statuses, 'neem geparkeerde sleutels over in LegacySettingsImport en zet ze op overgenomen');
    }

    public function test_the_targets_exist_here(): void
    {
        foreach (LegacySettingsMap::SAME_KEY as $key) {
            $this->assertTrue(SettingsRegistry::has($key), $key);
            $this->assertSame(LegacySettingsMap::TAKEN_OVER, LegacySettingsMap::MAP[$key]['status'], $key);
        }
        foreach (LegacySettingsMap::MODULE_SETTINGS as $module => [$oldKey]) {
            $this->assertNotNull(ModuleRegistry::find($module), $module);
            $this->assertArrayHasKey($oldKey, LegacySettingsMap::MAP, $oldKey);
        }
    }
}
