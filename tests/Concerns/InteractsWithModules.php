<?php

namespace Tests\Concerns;

use App\Authorization\PermissionRegistry;
use App\Authorization\PermissionSync;
use App\Modules\LicenseService;
use App\Modules\ModuleManager;
use App\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Gate;

/** Registriert Test-Module (Manifeste) zur Laufzeit: Register, Berechtigungen, Gates und Spiegel in der Datenbank. */
trait InteractsWithModules
{
    /** @param  string[]  $manifests */
    protected function useModules(array $manifests): void
    {
        config(['modules.manifests' => $manifests]);
        foreach ([ModuleRegistry::class, PermissionRegistry::class, ModuleManager::class, LicenseService::class, PermissionSync::class] as $abstract) {
            $this->app->forgetInstance($abstract);
        }
        foreach (app(PermissionRegistry::class)->keys() as $key) {
            Gate::define($key, fn ($user) => $user->hasPermission($key));
        }
        app(PermissionSync::class)->handle();
    }
}
