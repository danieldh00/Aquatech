<?php

namespace Tests\Feature\Domains\Settings;

use App\Domains\Settings\Legacy\LegacySettingsMap;
use App\Domains\Settings\ModuleRegistry;
use App\Domains\Settings\SettingsRegistry;
use Tests\TestCase;

/**
 * Every setting of the old app has a line in LegacySettingsMap (ADR 0085), so no setting is left behind silently at the
 * switch-over. The same comparison runs from hub/ in `scripts/omzetting/inventaris.mjs --check`.
 */
final class LegacySettingsMapTest extends TestCase
{
    /** @return list<string> */
    private static function oldKeys(): array
    {
        $source = (string) file_get_contents(base_path('../hub/backend/src/platform/settings.js'));
        $start = (int) strpos($source, 'const FIELDS = {');
        $block = substr($source, $start, (int) strpos($source, "\n};", $start) - $start);
        preg_match_all('/^ {2}([A-Za-z][A-Za-z0-9]*): \{/m', $block, $matches);

        return $matches[1];
    }

    public function test_every_old_setting_has_a_status_and_nothing_else_is_listed(): void
    {
        $old = self::oldKeys();
        $this->assertGreaterThan(50, count($old), 'FIELDS of the old app not found');

        $this->assertSame([], array_values(array_diff($old, array_keys(LegacySettingsMap::MAP))), 'Old settings without a line in LegacySettingsMap');
        $this->assertSame([], array_values(array_diff(array_keys(LegacySettingsMap::MAP), $old)), 'Lines in LegacySettingsMap for settings the old app no longer has');
    }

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
