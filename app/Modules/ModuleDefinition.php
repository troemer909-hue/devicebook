<?php

namespace App\Modules;

use App\Authorization\ModuleManifest;

/**
 * Erweiterung des Manifests um die Angaben der Modulverwaltung (Konzept 2, 22.3).
 * Ein Manifest ohne diese Schnittstelle gilt als optionales Modul in Version 1.0.0 ohne Abhängigkeiten.
 */
interface ModuleDefinition extends ModuleManifest
{
    /** Semantische Version des Moduls. */
    public function version(): string;

    /** @return string[] Kurznamen der Module, die aktiv sein müssen. */
    public function dependencies(): array;

    /** @return string[] Ereignisse, die das Modul veröffentlicht, z. B. "device.created". */
    public function events(): array;

    /** Nur für Serviceorganisationen sinnvoll (im Eigenbetrieb nicht verfügbar). */
    public function isServiceOnly(): bool;
}
