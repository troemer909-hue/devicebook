<?php

namespace App\Authorization;

/** Manifest aus einem Array (für die Kernmodule in config/modules.php). */
class ArrayManifest implements ModuleManifest
{
    /**
     * @param  string[]  $permissions
     * @param  array<string, string[]>  $defaultRoles
     */
    public function __construct(
        private readonly string $module,
        private readonly array $permissions,
        private readonly array $defaultRoles = [],
    ) {}

    public function module(): string
    {
        return $this->module;
    }

    public function permissions(): array
    {
        return $this->permissions;
    }

    public function defaultRoles(): array
    {
        return $this->defaultRoles;
    }
}
