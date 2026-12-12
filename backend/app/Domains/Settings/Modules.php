<?php

namespace App\Domains\Settings;

use LogicException;

/**
 * Which modules are on (Beheer > Modules). The own switches are stored in the setting `modules` (key => bool);
 * a key without a stored switch has the default from ModuleRegistry. Other domains ask `isOn`; routes use the
 * middleware `module:<key>`.
 */
final class Modules
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * Whether the module or part works: its own switch is on, the module it is part of is on and the module it
     * needs is on. An unknown key is a programming error.
     */
    public function isOn(string $key): bool
    {
        $module = ModuleRegistry::find($key) ?? throw new LogicException("Unknown module: {$key}");
        if ($module->partOf !== null && ! $this->isOn($module->partOf)) {
            return false;
        }
        if ($module->needs !== null && ! $this->isOn($module->needs)) {
            return false;
        }

        return $this->own($module);
    }

    /**
     * Every module with whether it works now (partOf and needs included). Small enough for /api/me.
     *
     * @return array<string, bool>
     */
    public function flags(): array
    {
        $flags = [];
        foreach (array_keys(ModuleRegistry::all()) as $key) {
            $flags[$key] = $this->isOn($key);
        }

        return $flags;
    }

    /**
     * Every module with its own switch, as Beheer > Modules shows it.
     *
     * @return array<string, bool>
     */
    public function switches(): array
    {
        return array_map($this->own(...), ModuleRegistry::all());
    }

    /**
     * Stores changed switches, all or nothing (the keys are validated before). Returns what really changed.
     *
     * @param  array<string, bool>  $wanted
     * @return array{on: list<string>, off: list<string>}
     */
    public function update(array $wanted): array
    {
        $switches = $this->switches();
        $changes = ['on' => [], 'off' => []];
        foreach ($wanted as $key => $value) {
            if (! array_key_exists($key, $switches)) {
                throw new LogicException("Unknown module: {$key}");
            }
            if ($switches[$key] !== $value) {
                $changes[$value ? 'on' : 'off'][] = $key;
                $switches[$key] = $value;
            }
        }
        if ($changes['on'] !== [] || $changes['off'] !== []) {
            $this->settings->set('modules', $switches);
        }

        return $changes;
    }

    private function own(ModuleDefinition $module): bool
    {
        $stored = $this->settings->array('modules')[$module->key] ?? null;

        return is_bool($stored) ? $stored : $module->default;
    }
}
