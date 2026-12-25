<?php

namespace App\Modules;

/** Beschreibung eines Moduls im Register. */
final class ModuleInfo
{
    /**
     * @param  string[]  $dependencies
     * @param  string[]  $events
     * @param  string[]  $permissions  vollständige Schlüssel, z. B. "devices.view"
     */
    public function __construct(
        public readonly string $name,
        public readonly string $version,
        public readonly array $dependencies,
        public readonly array $events,
        public readonly array $permissions,
        public readonly bool $core,
        public readonly bool $serviceOnly,
    ) {}
}
