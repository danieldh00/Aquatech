<?php

namespace App\Domains\Settings;

/**
 * One switch in Beheer > Modules: a module with a card of its own (`category`) or a part of a module (`partOf`).
 * `needs` = only works while that other module is on.
 */
final readonly class ModuleDefinition
{
    public function __construct(
        public string $key,
        public string $label,
        public ?string $category = null,
        public ?string $partOf = null,
        public ?string $needs = null,
        public bool $default = true,
        public string $summary = '',
    ) {}
}
