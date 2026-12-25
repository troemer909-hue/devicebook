<?php

namespace Tests\Support\Modules;

use App\Modules\ModuleDefinition;

class GammaManifest implements ModuleDefinition
{
    public function module(): string
    {
        return 'gamma';
    }

    public function permissions(): array
    {
        return ['view', 'manage'];
    }

    public function defaultRoles(): array
    {
        return ['tenant_admin' => ['view', 'manage'], 'employee' => ['view']];
    }

    public function version(): string
    {
        return '1.0.0';
    }

    public function dependencies(): array
    {
        return [];
    }

    public function events(): array
    {
        return ['gamma.created'];
    }

    public function isServiceOnly(): bool
    {
        return true;
    }
}
