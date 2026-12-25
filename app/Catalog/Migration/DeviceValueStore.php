<?php

namespace App\Catalog\Migration;

/**
 * Zugriff auf die Gerätewerte für die Migration. Die Geräteakte (DB-047) liefert die Eloquent-Umsetzung (mandantengebunden);
 * bis dahin ist EmptyDeviceValueStore gebunden, es gibt keine Geräte.
 */
interface DeviceValueStore
{
    /**
     * Geräte des Typs, die noch nicht auf der Zielversion stehen.
     *
     * @param  string[]|null  $ids  Auswahl; null = alle
     * @return iterable<DeviceRecord>
     */
    public function devicesToMigrate(string $deviceTypeId, string $targetVersionId, ?array $ids): iterable;

    /**
     * Neue Version, Werte und Vollständigkeit eines Geräts speichern (inklusive Index, siehe FieldValueIndexer).
     *
     * @param  array<string, mixed>  $values
     */
    public function saveMigrated(string $deviceId, string $targetVersionId, array $values, bool $incomplete): void;
}
