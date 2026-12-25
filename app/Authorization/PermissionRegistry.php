<?php

namespace App\Authorization;

use App\Enums\SystemRole;
use InvalidArgumentException;

/** Sammelt die Berechtigungen aller Modul-Manifeste (Katalog im Code, Spiegel in der Datenbank). */
class PermissionRegistry
{
    /** @var array<string, string> Schlüssel => Modul */
    private array $permissions = [];

    /** @var array<string, string[]> Rollenschlüssel => Berechtigungsschlüssel */
    private array $roleDefaults = [];

    /** @param  ModuleManifest[]  $manifests */
    public function __construct(array $manifests = [])
    {
        foreach ($manifests as $manifest) {
            $this->register($manifest);
        }
    }

    public function register(ModuleManifest $manifest): void
    {
        $module = $manifest->module();
        if (! preg_match('/^[a-z][a-z_]*$/', $module)) {
            throw new InvalidArgumentException("Ungültiger Modulname: $module");
        }
        $own = [];
        foreach ($manifest->permissions() as $action) {
            if (! preg_match('/^[a-z][a-z_]*$/', $action)) {
                throw new InvalidArgumentException("Ungültige Aktion '$action' in Modul $module");
            }
            $key = "$module.$action";
            if (isset($this->permissions[$key])) {
                throw new InvalidArgumentException("Berechtigung $key ist bereits registriert.");
            }
            $own[$key] = $module;
        }
        foreach ($manifest->defaultRoles() as $role => $actions) {
            if (SystemRole::tryFrom($role) === null) {
                throw new InvalidArgumentException("Unbekannte Standardrolle '$role' in Modul $module");
            }
            foreach ($actions as $action) {
                if (! isset($own["$module.$action"])) {
                    throw new InvalidArgumentException("Standardvergabe '$module.$action' an $role ist nicht im Manifest deklariert.");
                }
            }
        }
        // erst nach erfolgreicher Prüfung übernehmen
        $this->permissions += $own;
        foreach ($manifest->defaultRoles() as $role => $actions) {
            foreach ($actions as $action) {
                $this->roleDefaults[$role][] = "$module.$action";
            }
        }
    }

    /** @return string[] */
    public function keys(): array
    {
        $keys = array_keys($this->permissions);
        sort($keys);

        return $keys;
    }

    public function has(string $key): bool
    {
        return isset($this->permissions[$key]);
    }

    public function moduleOf(string $key): string
    {
        return $this->permissions[$key] ?? throw new InvalidArgumentException("Unbekannte Berechtigung: $key");
    }

    /** @return string[] */
    public function defaultsFor(SystemRole $role): array
    {
        $keys = array_values(array_unique($this->roleDefaults[$role->value] ?? []));
        sort($keys);

        return $keys;
    }

    public static function isPlatformKey(string $key): bool
    {
        return str_starts_with($key, 'platform.');
    }
}
