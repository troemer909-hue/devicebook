<?php

namespace Tests\Support\Modules;

use App\Modules\ModuleDefinition;

class BetaManifest implements ModuleDefinition
{
    public function module(): string
    {
        return 'beta';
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
        return '2.0.0';
    }

    public function dependencies(): array
    {
        return ['alpha'];
    }

    public function events(): array
    {
        return ['beta.created'];
    }

    public function isServiceOnly(): bool
    {
        return false;
    }
}
