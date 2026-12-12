<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\ModuleRegistry;
use App\Domains\Settings\Modules;

/**
 * Beheer > Modules as the API returns it: the categories and per switch its own setting and whether it works now.
 */
final class ModulesData
{
    /**
     * @return array{data: list<array{key: string, label: string, summary: string, category: string|null, part_of: string|null, needs: string|null, default: bool, enabled: bool, on: bool}>, categories: list<array{key: string, label: string}>}
     */
    public static function from(Modules $modules): array
    {
        $switches = $modules->switches();
        $data = [];
        foreach (ModuleRegistry::all() as $key => $module) {
            $data[] = [
                'key' => $key,
                'label' => $module->label,
                'summary' => $module->summary,
                'category' => $module->category,
                'part_of' => $module->partOf,
                'needs' => $module->needs,
                'default' => $module->default,
                'enabled' => $switches[$key],
                'on' => $modules->isOn($key),
            ];
        }
        $categories = [];
        foreach (ModuleRegistry::CATEGORIES as $key => $label) {
            $categories[] = ['key' => $key, 'label' => $label];
        }

        return ['data' => $data, 'categories' => $categories];
    }
}
