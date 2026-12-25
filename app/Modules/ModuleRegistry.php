<?php

namespace App\Modules;

use App\Authorization\ModuleManifest;
use InvalidArgumentException;

/**
 * Register aller Module (Kern und optionale). Prüft beim Aufbau: bekannte Abhängigkeiten, keine Zyklen,
 * Kernmodule hängen nicht von optionalen Modulen ab.
 */
class ModuleRegistry
{
    /** @var array<string, ModuleInfo> */
    private array $modules = [];

    /**
     * @param  array<int, array{0: ModuleManifest, 1: bool}>  $entries  Manifest und Kennzeichen „Kernmodul“
     */
    public function __construct(array $entries)
    {
        foreach ($entries as [$manifest, $core]) {
            $this->add($manifest, $core);
        }
        $this->validate();
    }

    private function add(ModuleManifest $manifest, bool $core): void
    {
        $name = $manifest->module();
        if (isset($this->modules[$name])) {
            throw new InvalidArgumentException("Modul $name ist bereits registriert.");
        }
        $def = $manifest instanceof ModuleDefinition ? $manifest : null;
        $this->modules[$name] = new ModuleInfo(
            $name,
            $def?->version() ?? '1.0.0',
            $def?->dependencies() ?? [],
            $def?->events() ?? [],
            array_map(fn (string $a) => "$name.$a", $manifest->permissions()),
            $core,
            $def?->isServiceOnly() ?? false,
        );
    }

    private function validate(): void
    {
        foreach ($this->modules as $module) {
            foreach ($module->dependencies as $dependency) {
                if (! isset($this->modules[$dependency])) {
                    throw new InvalidArgumentException("Modul {$module->name} hängt von unbekanntem Modul $dependency ab.");
                }
                if ($module->core && ! $this->modules[$dependency]->core) {
                    throw new InvalidArgumentException("Kernmodul {$module->name} darf nicht von optionalem Modul $dependency abhängen.");
                }
            }
        }
        // Zyklen: Tiefensuche mit Pfad
        $state = [];
        foreach (array_keys($this->modules) as $name) {
            $this->visit($name, $state, []);
        }
    }

    /** @param  array<string, int>  $state  1 = in Bearbeitung, 2 = fertig */
    private function visit(string $name, array &$state, array $path): void
    {
        if (($state[$name] ?? 0) === 2) {
            return;
        }
        if (($state[$name] ?? 0) === 1) {
            throw new InvalidArgumentException('Zyklische Modulabhängigkeit: '.implode(' → ', [...$path, $name]));
        }
        $state[$name] = 1;
        foreach ($this->modules[$name]->dependencies as $dependency) {
            $this->visit($dependency, $state, [...$path, $name]);
        }
        $state[$name] = 2;
    }

    /** @return array<string, ModuleInfo> */
    public function all(): array
    {
        return $this->modules;
    }

    public function has(string $name): bool
    {
        return isset($this->modules[$name]);
    }

    public function get(string $name): ModuleInfo
    {
        return $this->modules[$name] ?? throw new InvalidArgumentException("Unbekanntes Modul: $name");
    }

    /** @return string[] Namen der Module, die direkt von $name abhängen. */
    public function dependentsOf(string $name): array
    {
        return array_values(array_map(
            fn (ModuleInfo $m) => $m->name,
            array_filter($this->modules, fn (ModuleInfo $m) => in_array($name, $m->dependencies, true)),
        ));
    }

    /** Modul eines Berechtigungsschlüssels, z. B. "devices.view" → "devices". */
    public function moduleOfPermission(string $key): ?string
    {
        $module = strstr($key, '.', true);

        return $module !== false && isset($this->modules[$module]) ? $module : null;
    }
}
