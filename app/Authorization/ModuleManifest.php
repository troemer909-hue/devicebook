<?php

namespace App\Authorization;

/**
 * Beschreibt die Berechtigungen eines Moduls (Konzept 2, 22.3).
 * Neue Module registrieren sich über config('modules.manifests') und erweitern den Katalog,
 * ohne Änderung am Rollenmodell.
 */
interface ModuleManifest
{
    /** Kurzname des Moduls, z. B. "users". Kleinbuchstaben und Unterstriche. */
    public function module(): string;

    /** @return string[] Aktionen, z. B. ['view', 'manage'] → Berechtigungen "users.view", "users.manage". */
    public function permissions(): array;

    /**
     * Standardvergabe an die Standardrollen.
     *
     * @return array<string, string[]> Rollenschlüssel (SystemRole) => Aktionen dieses Moduls
     */
    public function defaultRoles(): array;
}
