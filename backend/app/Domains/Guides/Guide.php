<?php

namespace App\Domains\Guides;

/**
 * A short guide for whoever tests a new feature (Melding: TAK-0401): what it is, what must be switched on first and
 * the steps. One file per guide in resources/guides, which returns this object. Texts are Dutch: the tester reads them.
 */
final readonly class Guide
{
    /**
     * @param  list<string>  $screens  Paths in the app this guide is about; the first one is opened from the guide.
     * @param  list<string>  $steps
     * @param  list<string>  $modules  Keys of ModuleRegistry that must be on.
     * @param  list<string>  $rights  Keys of Rights the tester needs, all of them.
     * @param  list<string>  $settings  What must be filled in or set up first, in words.
     */
    public function __construct(
        public string $melding,
        public string $title,
        public string $what,
        public array $screens,
        public array $steps,
        public array $modules = [],
        public array $rights = [],
        public array $settings = [],
    ) {}
}
